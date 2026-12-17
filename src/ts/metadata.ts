/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { normalizeFieldName } from './misc';
import { Metadata, metadataGroupFields, metadataGroupId } from './Metadata.class';
import { ExtraFieldInputType } from './metadataInterfaces';
import type { ExtraFieldProperties, ValidMetadata } from './metadataInterfaces';
import JsonEditorHelper from './JsonEditorHelper.class';
import { JsonEditorActions } from './JsonEditorActions.class';
import { ApiC } from './api';
import i18next from './i18n';
import { merge } from 'lodash-es';
import { notify } from './notify';
import { entity } from './getEntity';
import { on } from './handlers';
import { hideModal, onModalEvent, showModalAndFocusFirstInput } from './common';

const input = (id: string) => document.getElementById(id) as HTMLInputElement;
const select = (id: string) => document.getElementById(id) as HTMLSelectElement;
const isChoice = (type: ExtraFieldInputType): boolean => [ExtraFieldInputType.Select, ExtraFieldInputType.Radio].includes(type);

function fieldTypeChanged(): void {
  const type = select('newFieldTypeSelect').value as ExtraFieldInputType;
  document.querySelectorAll<HTMLInputElement>('#metadataFieldTypes input[type="radio"]').forEach(radio => {
    radio.checked = radio.value === type;
  });
  const key = isChoice(type) ? 'selectradio' : (
    [ExtraFieldInputType.Text, ExtraFieldInputType.Number, ExtraFieldInputType.Checkbox].includes(type) ? type : 'classic'
  );
  const valueInput = input('newFieldValueInput');
  valueInput.type = type;
  document.querySelectorAll<HTMLElement>('[id^="newFieldContentDiv_"]').forEach(div => {
    const active = div.id === 'newFieldContentDiv_' + key;
    div.hidden = !active;
    div.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('input, textarea, select')
      .forEach(control => control.disabled = !active);
  });
  document.getElementById('emptyValueDiv').hidden = !isChoice(type);
}

function addChoice(container: HTMLElement, value = ''): HTMLInputElement {
  const label = container === document.getElementById('unitChoicesInputDiv') ? 'availableUnitsInputLabel' : 'choicesInputLabel';
  const row = document.createElement('div');
  row.classList.add('input-group', 'mb-1', 'metadata-choice');
  const choice = document.createElement('input');
  choice.type = 'text';
  choice.autocomplete = 'off';
  choice.className = 'form-control';
  choice.value = value;
  choice.setAttribute('aria-labelledby', label);
  const append = document.createElement('div');
  append.className = 'input-group-append';
  const remove = document.createElement('button');
  remove.type = 'button';
  remove.className = 'btn btn-ghost';
  remove.dataset.action = 'remove-self';
  remove.setAttribute('aria-label', i18next.t('remove'));
  remove.textContent = '×';
  append.append(remove);
  row.append(choice, append);
  container.append(row);
  return choice;
}

function putChoices(id: string, values: string[], minimum: number): void {
  const container = document.getElementById(id);
  container.replaceChildren();
  values.forEach(value => addChoice(container, value));
  for (let index = values.length; index < minimum; index++) addChoice(container);
}

function choices(id: string): string[] {
  return Array.from(document.getElementById(id).querySelectorAll('input'), option => option.value.trim()).filter(Boolean);
}

function firstValue(field?: ExtraFieldProperties): string {
  return String((Array.isArray(field?.value) ? field.value[0] : field?.value) ?? '');
}

function readField(previous?: ExtraFieldProperties): ExtraFieldProperties {
  const type = select('newFieldTypeSelect').value as ExtraFieldInputType;
  const sameType = (previous?.type ?? ExtraFieldInputType.Text) === type;
  const field: ExtraFieldProperties = {
    ...previous,
    type,
    value: '',
  };
  const description = input('newFieldDescriptionInput').value.trim();
  field.description = description || undefined;
  field.required = input('requiredSwitch').checked || undefined;
  field.blank_value_on_duplicate = input('blankValueOnDuplicateSwitch').checked || undefined;
  field.allow_multi_values = input('newFieldAllowMultiSelect').checked || undefined;
  delete field.options;
  delete field.units;
  delete field.unit;

  let value = firstValue(previous);
  const startEmpty = isChoice(type) && input('newFieldEmptyValueCheckbox').checked;
  if (isChoice(type)) {
    field.options = choices('choicesInputDiv');
    value = startEmpty ? '' : (sameType && field.options.includes(value) ? value : field.options[0] ?? '');
  } else if (type === ExtraFieldInputType.Number) {
    field.units = choices('unitChoicesInputDiv');
    field.unit = field.units.includes(previous?.unit) ? previous.unit : field.units[0] ?? previous?.unit ?? '';
    value = input('newFieldNumberValueInput').value;
  } else if (type === ExtraFieldInputType.Checkbox) {
    value = select('newFieldCheckboxDefaultSelect').value === 'checked' ? 'on' : '';
  } else if (type === ExtraFieldInputType.Text) {
    value = (document.getElementById('newFieldValueTextArea') as HTMLTextAreaElement).value.trim();
  } else {
    value = input('newFieldValueInput').value.trim();
  }

  if (field.allow_multi_values) {
    const remaining = sameType && !startEmpty && Array.isArray(previous?.value) ? previous.value.slice(1) : [];
    field.value = [value, ...remaining];
    if (isChoice(type) && !startEmpty) field.value = field.value.filter(item => field.options.includes(String(item)));
    if (field.value.length === 0) field.value = [''];
  } else {
    field.value = value;
  }
  return field;
}

const metadataDiv = document.getElementById('metadataDiv');
if (metadataDiv && entity.id) {
  const editor = new JsonEditorHelper(entity);
  if (document.getElementById('json-editor')) {
    new JsonEditorActions().init(editor, true);
  }
  const metadataModel = editor.MetadataC;
  void metadataModel.display('edit');

  const builder = '#fieldBuilderModal';
  const moveModal = '#metadataMoveModal';
  const renameModal = '#metadataRenameGroupModal';
  const builderForm = document.getElementById('newFieldForm') as HTMLFormElement;
  const groupForm = document.getElementById('metadataGroupForm') as HTMLFormElement;
  const renameGroupForm = document.getElementById('metadataRenameGroupForm') as HTMLFormElement;
  const renameGroupSubmit = renameGroupForm.querySelector<HTMLButtonElement>('[type="submit"]');
  const moveForm = document.getElementById('metadataMoveForm') as HTMLFormElement;
  const addGroupBtn = document.getElementById('metadataAddGroup');
  const groupSelect = select('newFieldGroupSelect');
  const typeSelect = select('newFieldTypeSelect');
  const typeTiles = document.getElementById('metadataFieldTypes');
  const description = document.getElementById('fieldBuilderDescription') as HTMLDetailsElement;
  const defaultValues = builderForm.querySelectorAll<HTMLDetailsElement>('[data-field-default]');
  const fieldName = input('newFieldKeyInput');
  const groupName = input('metadataGroupName');
  const newGroupName = input('metadataRenameGroupName');
  const title = document.getElementById('fieldBuilderTitle');
  const saveButton = builderForm.querySelector<HTMLButtonElement>('[data-action="save-new-field"]');
  const editButton = builderForm.querySelector<HTMLButtonElement>('[data-action="edit-extra-field"]');
  let fieldKey: string | undefined;
  let renameGroupId: number | undefined;
  let movingField: string | undefined;
  let dragged: {kind: 'field'; name: string} | {kind: 'group'; id: number} | undefined;
  let dropHighlight: HTMLElement | undefined;

  function mutate(change: (metadata: ValidMetadata) => boolean): Promise<boolean> {
    return metadataModel.runUpdate(async () => {
      const metadata = await metadataModel.read() as ValidMetadata;
      if (!change(metadata)) return false;
      await metadataModel.update(metadata);
      return true;
    }).catch(() => false);
  }

  function fieldRow(name: string): HTMLElement {
    return metadataDiv.querySelector<HTMLElement>(`[data-name="${CSS.escape(name)}"]`);
  }

  function groupSection(id: number): HTMLElement {
    return metadataDiv.querySelector<HTMLElement>(`[data-metadata-group="${id}"]`);
  }

  function revealField(name: string, focusGrip = false): void {
    const row = fieldRow(name);
    if (!row) return;
    const body = row.closest<HTMLElement>('[data-metadata-group-body]');
    if (body.hidden) row.closest('.metadata-group').querySelector<HTMLButtonElement>('.metadata-group-toggle').click();
    row.scrollIntoView({block: 'nearest'});
    if (focusGrip) row.querySelector<HTMLButtonElement>('.metadata-field-grip').focus({preventScroll: true});
  }

  function insertField(metadata: ValidMetadata, name: string, groupId: number, before?: string): void {
    const field = metadata.extra_fields[name];
    const order = metadataGroupFields(metadata, groupId).filter(key => key !== name);
    const index = before === undefined ? -1 : order.indexOf(before);
    order.splice(index < 0 ? order.length : index, 0, name);
    if (groupId === -1) delete field.group_id;
    else field.group_id = groupId;
    order.forEach((key, position) => { metadata.extra_fields[key].position = position; });
  }

  async function moveField(name: string, groupId: number, before?: string): Promise<boolean> {
    if (name === before) return false;
    const changed = await mutate(metadata => {
      if (!Object.hasOwn(metadata.extra_fields ?? {}, name)) return false;
      if (groupId !== -1 && !metadata.elabftw?.extra_fields_groups?.some(group => group.id === groupId)) return false;
      insertField(metadata, name, groupId, before);
      return true;
    });
    return changed;
  }

  onModalEvent(builder, 'hide', event => {
    if (saveButton.disabled) event.preventDefault();
  });
  onModalEvent(builder, 'hidden', () => {
    fieldKey = undefined;
    builderForm.reset();
    builderForm.querySelectorAll('[data-temporary-type]').forEach(element => element.remove());
    fieldName.setCustomValidity('');
    description.open = false;
    defaultValues.forEach(details => { details.open = false; });
    putChoices('choicesInputDiv', [], 2);
    putChoices('unitChoicesInputDiv', [], 0);
    title.textContent = title.dataset.add;
    saveButton.hidden = false;
    editButton.hidden = true;
    fieldTypeChanged();
  });
  typeSelect.addEventListener('change', fieldTypeChanged);
  typeTiles.addEventListener('change', event => {
    const radio = event.target as HTMLInputElement;
    if (!radio.checked) return;
    typeSelect.value = radio.value;
    fieldTypeChanged();
  });
  fieldName.addEventListener('input', () => fieldName.setCustomValidity(''));
  builderForm.addEventListener('invalid', event => {
    const details = (event.target as HTMLElement).closest<HTMLDetailsElement>('[data-field-default]');
    if (details) details.open = true;
  }, true);

  on('metadata-add-field', el => {
    groupSelect.value = (el.closest<HTMLElement>('[data-metadata-group]')).dataset.metadataGroup;
    showModalAndFocusFirstInput(builder);
  });

  on('metadata-edit-field', async el => {
    const name = el.closest<HTMLElement>('[data-name]').dataset.name;
    const metadata = await metadataModel.read().catch(() => undefined) as ValidMetadata | undefined;
    if (!metadata || !Object.hasOwn(metadata.extra_fields ?? {}, name)) return;
    const field = metadata.extra_fields[name];
    fieldKey = name;
    fieldName.value = name;
    title.textContent = title.dataset.edit;
    saveButton.hidden = true;
    editButton.hidden = false;
    groupSelect.value = String(metadataGroupId(metadata, field));
    const type = field.type?.trim() || ExtraFieldInputType.Text;
    if (!Array.from(typeSelect.options).some(option => option.value === type)) {
      const option = new Option(type, type);
      option.dataset.temporaryType = 'true';
      typeSelect.add(option);

      // Older or imported metadata can use a type outside the usual picker.
      const tile = typeTiles.firstElementChild.cloneNode(true) as HTMLElement;
      tile.dataset.temporaryType = 'true';
      tile.querySelector('input').value = type;
      tile.querySelector('[data-metadata-type-label]').textContent = type;
      tile.querySelector('[data-metadata-type-icon]').className = 'fas fa-circle-question fa-fw';
      typeTiles.append(tile);
    }
    typeSelect.value = type;
    const value = firstValue(field);
    input('newFieldDescriptionInput').value = field.description ?? '';
    description.open = Boolean(field.description);
    (document.getElementById('newFieldValueTextArea') as HTMLTextAreaElement).value = value;
    fieldTypeChanged();
    input('newFieldValueInput').value = value;
    input('newFieldNumberValueInput').value = value;
    input('blankValueOnDuplicateSwitch').checked = Boolean(field.blank_value_on_duplicate);
    input('requiredSwitch').checked = Boolean(field.required);
    input('newFieldAllowMultiSelect').checked = Boolean(field.allow_multi_values);
    input('newFieldEmptyValueCheckbox').checked = Array.isArray(field.value) ? field.value.every(item => item === '') : value === '';
    select('newFieldCheckboxDefaultSelect').value = value === 'on' ? 'checked' : 'unchecked';
    defaultValues.forEach(details => {
      const control = details.querySelector<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>('input, textarea, select');
      const hasValue = control.id === 'newFieldCheckboxDefaultSelect' ? control.value === 'checked' : control.value !== '';
      details.open = !control.disabled && hasValue;
    });
    putChoices('choicesInputDiv', field.options ?? [], 2);
    putChoices('unitChoicesInputDiv', field.units ?? [], 0);
    showModalAndFocusFirstInput(builder);
  });

  async function saveField(): Promise<void> {
    if (saveButton.disabled) return;
    if (!builderForm.reportValidity()) return;
    const original = fieldKey;
    const name = fieldName.value === original ? original : normalizeFieldName(fieldName.value);
    if (!name?.trim()) return;
    const groupId = Number(groupSelect.value);
    const controls = Array.from(builderForm.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | HTMLButtonElement>(
      'input:not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled)',
    ));
    controls.forEach(control => control.disabled = true);
    let changed = false;
    try {
      changed = await mutate(metadata => {
        const fields = metadata.extra_fields ?? {};
        if (name !== original && Object.hasOwn(fields, name)) {
          fieldName.setCustomValidity(fieldName.dataset.duplicate);
          return false;
        }
        if (original !== undefined && !Object.hasOwn(fields, original)) return false;
        const previous = original === undefined ? undefined : fields[original];
        const field = readField(previous);
        metadata.extra_fields = original === undefined
          ? {...fields, [name]: field}
          : Object.fromEntries(Object.entries(fields).map(([key, value]) => key === original ? [name, field] : [key, value]));
        const destination = metadata.elabftw?.extra_fields_groups?.some(group => group.id === groupId) ? groupId : -1;
        if (!previous || metadataGroupId(metadata, previous) !== destination) insertField(metadata, name, destination);
        return true;
      });
    } finally {
      controls.forEach(control => control.disabled = false);
    }
    if (changed) {
      hideModal(builder);
      revealField(name);
    } else {
      fieldName.reportValidity();
    }
  }
  on('save-new-field', saveField);
  on('edit-extra-field', saveField);
  builderForm.addEventListener('submit', event => {
    event.preventDefault();
    (fieldKey === undefined ? saveButton : editButton).click();
  });
  on('new-field-add-option', el => addChoice(document.getElementById(el.dataset.choices)).focus());
  on('remove-self', el => el.closest('.metadata-choice')?.remove());

  on('metadata-rm-field', el => {
    const name = el.closest<HTMLElement>('[data-name]').dataset.name;
    if (!confirm(i18next.t('generic-delete-warning'))) return;
    return mutate(metadata => {
      if (!Object.hasOwn(metadata.extra_fields ?? {}, name)) return false;
      delete metadata.extra_fields[name];
      metadataModel.cleanupMetadata(metadata);
      return true;
    });
  });

  on('metadata-toggle-readonly', el => {
    const name = el.closest<HTMLElement>('[data-name]').dataset.name;
    return mutate(metadata => {
      if (!Object.hasOwn(metadata.extra_fields ?? {}, name)) return false;
      const field = metadata.extra_fields[name];
      field.readonly = !field.readonly;
      return true;
    });
  });

  on('metadata-add-group', () => {
    groupName.value = '';
    groupName.setCustomValidity('');
    groupForm.hidden = false;
    addGroupBtn.setAttribute('aria-expanded', 'true');
    groupName.focus();
  });

  function closeGroupForm(): void {
    groupForm.hidden = true;
    addGroupBtn.setAttribute('aria-expanded', 'false');
    addGroupBtn.focus();
  }

  on('metadata-cancel-group', closeGroupForm);
  groupName.addEventListener('input', () => groupName.setCustomValidity(''));
  newGroupName.addEventListener('input', () => newGroupName.setCustomValidity(''));

  async function saveGroupName(control: HTMLInputElement, id?: number): Promise<number | undefined> {
    const name = control.value.trim();
    if (!name) return;
    const changed = await mutate(metadata => {
      const config = metadata.elabftw ??= {};
      const groups = config.extra_fields_groups ??= [];
      if (groups.some(group => group.id !== id && group.name === name)) {
        control.setCustomValidity(control.dataset.duplicate);
        control.reportValidity();
        return false;
      }
      if (id === undefined) {
        id = Math.max(0, ...groups.map(group => group.id)) + 1;
        groups.push({id, name});
      } else {
        const group = groups.find(group => group.id === id);
        if (!group) return false;
        group.name = name;
      }
      return true;
    });
    return changed ? id : undefined;
  }

  groupForm.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = groupForm.querySelector<HTMLButtonElement>('[type="submit"]');
    if (submit.disabled) return;
    submit.disabled = true;
    try {
      const id = await saveGroupName(groupName);
      if (id !== undefined) {
        closeGroupForm();
        groupSection(id)?.querySelector<HTMLElement>('.metadata-group-toggle')?.focus();
      }
    } finally {
      submit.disabled = false;
    }
  });

  on('metadata-rename-group', el => {
    const group = el.closest<HTMLElement>('[data-metadata-group]');
    renameGroupId = Number(group.dataset.metadataGroup);
    newGroupName.value = group.querySelector('[data-metadata-group-name]').textContent;
    newGroupName.setCustomValidity('');
    showModalAndFocusFirstInput(renameModal);
  });
  onModalEvent(renameModal, 'hide', event => {
    if (renameGroupSubmit.disabled) event.preventDefault();
  });
  onModalEvent(renameModal, 'hidden', () => {
    groupSection(renameGroupId)?.querySelector<HTMLElement>('[data-action="metadata-rename-group"]')?.focus();
    renameGroupId = undefined;
  });

  renameGroupForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (renameGroupSubmit.disabled || renameGroupId === undefined) return;
    renameGroupSubmit.disabled = true;
    let id: number | undefined;
    try {
      id = await saveGroupName(newGroupName, renameGroupId);
    } finally {
      renameGroupSubmit.disabled = false;
    }
    if (id !== undefined) hideModal(renameModal);
  });

  async function moveGroup(id: number, targetId: number, after: boolean): Promise<void> {
    if (id === -1 || targetId === -1 || id === targetId) return;
    const changed = await mutate(metadata => {
      const groups = metadata.elabftw?.extra_fields_groups ?? [];
      const index = groups.findIndex(group => group.id === id);
      const target = groups.findIndex(group => group.id === targetId);
      if (index < 0 || target < 0) return false;
      const destination = target + (after ? 1 : 0) - (index < target ? 1 : 0);
      if (destination === index) return false;
      const [group] = groups.splice(index, 1);
      groups.splice(destination, 0, group);
      return true;
    });
    if (changed) groupSection(id)?.querySelector<HTMLButtonElement>('.metadata-group-grip')?.focus();
  }

  on('metadata-delete-group', el => {
    const id = Number(el.closest<HTMLElement>('[data-metadata-group]').dataset.metadataGroup);
    if (!confirm(el.dataset.confirm)) return;
    return mutate(metadata => {
      const groups = metadata.elabftw?.extra_fields_groups;
      if (!groups?.some(group => group.id === id)) return false;
      const fields = metadataGroupFields(metadata, id);
      fields.forEach(name => insertField(metadata, name, -1));
      metadata.elabftw.extra_fields_groups = groups.filter(group => group.id !== id);
      metadataModel.cleanupMetadata(metadata);
      return true;
    });
  });

  onModalEvent(moveModal, 'shown', () => select('metadataMoveGroup').focus());
  on('metadata-move-field', el => {
    movingField = el.closest<HTMLElement>('[data-name]').dataset.name;
    const id = el.closest<HTMLElement>('[data-metadata-group]').dataset.metadataGroup;
    document.getElementById('metadataMoveFieldName').textContent = movingField;
    select('metadataMoveGroup').replaceChildren(
      ...Array.from(groupSelect.options).filter(option => option.value !== id)
        .map(option => new Option(option.text, option.value)),
    );
    showModalAndFocusFirstInput(moveModal);
  });
  moveForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (movingField === undefined) return;
    const submit = moveForm.querySelector<HTMLButtonElement>('[type="submit"]');
    if (submit.disabled) return;
    submit.disabled = true;
    try {
      if (await moveField(movingField, Number(select('metadataMoveGroup').value))) {
        const name = movingField;
        hideModal(moveModal);
        revealField(name);
      }
    } catch {
      // The API client reports the error.
    } finally {
      submit.disabled = false;
    }
  });

  function clearDrop(): void {
    dropHighlight?.classList.remove('metadata-drop-before', 'metadata-drop-after', 'metadata-drop-group');
    dropHighlight = undefined;
  }

  function afterTarget(target: HTMLElement, event: DragEvent): boolean {
    const rect = target.getBoundingClientRect();
    return event.clientY >= rect.top + rect.height / 2;
  }

  metadataDiv.addEventListener('dragstart', event => {
    const grip = (event.target as HTMLElement).closest('.metadata-group-grip:not(:disabled), .metadata-field-grip');
    if (!grip || !event.dataTransfer) return;
    dragged = grip.classList.contains('metadata-group-grip')
      ? {kind: 'group', id: Number(grip.closest<HTMLElement>('[data-metadata-group]').dataset.metadataGroup)}
      : {kind: 'field', name: grip.closest<HTMLElement>('[data-name]').dataset.name};
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', dragged.kind === 'group' ? String(dragged.id) : dragged.name);
  });
  metadataDiv.addEventListener('dragover', event => {
    const target = event.target as HTMLElement;
    const group = target.closest<HTMLElement>('[data-metadata-group]');
    if (!dragged || !group || !event.dataTransfer) return;
    clearDrop();
    if (dragged.kind === 'group') {
      const targetId = Number(group.dataset.metadataGroup);
      if (targetId === -1 || targetId === dragged.id) return;
    }
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
    const row = dragged.kind === 'field' ? target.closest<HTMLElement>('[data-name]') : group;
    dropHighlight = row ?? group;
    dropHighlight.classList.add(row
      ? (afterTarget(row, event) ? 'metadata-drop-after' : 'metadata-drop-before')
      : 'metadata-drop-group');
  });
  metadataDiv.addEventListener('dragleave', event => {
    if (!(event.relatedTarget instanceof Node) || !metadataDiv.contains(event.relatedTarget)) clearDrop();
  });
  metadataDiv.addEventListener('dragend', () => {
    dragged = undefined;
    clearDrop();
  });
  metadataDiv.addEventListener('drop', event => {
    const target = event.target as HTMLElement;
    const group = target.closest<HTMLElement>('[data-metadata-group]');
    if (!dragged || !group) return;
    event.preventDefault();
    const source = dragged;
    dragged = undefined;
    clearDrop();
    const groupId = Number(group.dataset.metadataGroup);
    if (source.kind === 'group') {
      void moveGroup(source.id, groupId, afterTarget(group, event));
      return;
    }
    const row = target.closest<HTMLElement>('[data-name]');
    const before = row && afterTarget(row, event) ? row.nextElementSibling as HTMLElement : row;
    if (row?.dataset.name === source.name) return;
    void moveField(source.name, groupId, before?.dataset.name).then(changed => {
      if (changed) revealField(source.name, true);
    });
  });

  metadataDiv.addEventListener('keydown', event => {
    const grip = (event.target as HTMLElement).closest('.metadata-group-grip:not(:disabled), .metadata-field-grip');
    if (!grip || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
    event.preventDefault();
    if (grip.classList.contains('metadata-group-grip')) {
      const group = grip.closest<HTMLElement>('[data-metadata-group]');
      const down = event.key === 'ArrowDown';
      const sibling = (down ? group.nextElementSibling : group.previousElementSibling) as HTMLElement | null;
      if (sibling) void moveGroup(Number(group.dataset.metadataGroup), Number(sibling.dataset.metadataGroup), down);
      return;
    }
    const row = grip.closest<HTMLElement>('[data-name]');
    const sibling = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
    if (!sibling) return;
    const before = event.key === 'ArrowUp' ? sibling : sibling.nextElementSibling;
    const groupId = Number(row.closest<HTMLElement>('[data-metadata-group]').dataset.metadataGroup);
    const name = row.dataset.name;
    void moveField(name, groupId, (before as HTMLElement | null)?.dataset.name).then(changed => {
      if (changed) revealField(name, true);
    });
  });

  document.getElementById('fieldLoaderModal').addEventListener('click', async event => {
    const el = (event.target as HTMLElement).closest<HTMLElement>('[data-action]');
    if (!el) return;
    const textarea = document.getElementById('loadMetadataTextarea') as HTMLTextAreaElement;
    if (el.dataset.action === 'load-metadata-from') {
      const id = select(`loadMetadataSelect_${el.dataset.target}`).value;
      if (!id) return;
      const json = JSON.parse((await ApiC.getJson(`${el.dataset.target}/${id}`)).metadata);
      textarea.value = JSON.stringify(json, null, 2);
      (document.getElementById('applyMetadataLoadBtn') as HTMLButtonElement).disabled = json === null;
    } else if (el.dataset.action === 'load-metadata-from-textarea') {
      await metadataModel.runUpdate(async () => {
        const metadata = await metadataModel.read();
        await metadataModel.update(merge(JSON.parse(textarea.value), metadata));
        textarea.value = '';
      });
      metadataDiv.scrollIntoView({behavior: 'smooth'});
    }
  });

  putChoices('choicesInputDiv', [], 2);
  putChoices('unitChoicesInputDiv', [], 0);
  fieldTypeChanged();
}
