/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

export interface ValidMetadata {
  elabftw?: MetadataElabftw,
  extra_fields: ExtraField,
}

export interface ExtraField {
  [key: string]: ExtraFieldProperties,
}

export enum ExtraFieldInputType {
  Checkbox = 'checkbox',
  Compounds = 'compounds',
  Date = 'date',
  DateTime = 'datetime-local',
  Email = 'email',
  Experiments = 'experiments',
  Number = 'number',
  Radio = 'radio',
  Items = 'items',
  Select = 'select',
  Text = 'text',
  Time = 'time',
  Uploads = 'uploads',
  Users = 'users',
  Url = 'url',
}

export interface ExtraFieldProperties {
  type?: ExtraFieldInputType;
  value: string|number|Array<string|number>;
  group_id?: number;
  position?: number;
  options?: string[];
  value_labels?: string[];
  description?: string;
  allow_multi_values?: boolean;
  required?: boolean;
  unit?: string;
  units?: string[];
  readonly?: boolean;
  element?: HTMLElement;
  // semantic meaning of the field itself, independent from its name
  field_name_ontology?: OntologyTermRef;
  // values must be selected from this ontology, optionally restricted to a branch
  value_ontology?: ValueOntology;
  // IRI of the selected value(s): a string, or a list index-aligned with value
  value_iri?: string|string[];
  // for dropdown and radio: IRI of each option, index-aligned with options ('' for a plain option)
  option_iris?: string[];
}

export interface OntologyTermRef {
  ontology: string;
  iri: string;
  label: string;
}

export interface ValueOntology {
  provider_id?: number;
  ontology: string;
  root_iri?: string;
  root_label?: string;
}

export interface MetadataElabftw {
  extra_fields_groups?: Array<ExtraFieldsGroup>,
}

export interface ExtraFieldsGroup {
  id: number,
  name: string,
}
