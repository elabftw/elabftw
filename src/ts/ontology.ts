/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import Autocomplete from './Autocomplete.class';
import type { AutocompleteItem } from './Autocomplete.class';
import { ApiC } from './api';
import { Model } from './interfaces';
import i18next from './i18n';

// normalized term, as returned by api/v2/ontology_terms
export interface OntologyTerm {
  iri: string;
  label: string;
  ontology: string;
  ontology_prefix?: string;
  obo_id?: string;
  short_form?: string;
  description?: string;
  is_obsolete?: boolean;
}

// normalized ontology, as returned by api/v2/ontologies
export interface Ontology {
  id: string;
  title: string;
  prefix: string;
  description?: string;
}

type TermItem = AutocompleteItem & { term?: OntologyTerm };
type OntologyItem = AutocompleteItem & { ontology?: Ontology };

const MIN_LENGTH = 2;

export function searchOntologies(query: string, limit = 20): Promise<Ontology[]> {
  return ApiC.getJson(Model.Ontologies, { q: query, limit: String(limit) });
}

export function searchTerms(query: string, ontology: string, root = '', limit = 20): Promise<OntologyTerm[]> {
  const params: Record<string, string> = { q: query, limit: String(limit) };
  if (ontology) {
    params.ontology = ontology;
  }
  if (root) {
    params.root = root;
  }
  return ApiC.getJson(Model.OntologyTerms, params);
}

export function formatTerm(term: OntologyTerm): string {
  const identifier = term.obo_id || term.short_form || term.iri;
  const ontology = term.ontology_prefix || term.ontology;
  return `${term.label} (${identifier}${ontology && !identifier.startsWith(`${ontology}:`) ? ` - ${ontology}` : ''})`;
}

/**
 * Autocomplete on ontology terms. The input receives the label, onSelect receives the full term with its IRI.
 * getOntology and getRoot are read for every search, so they can follow other inputs of a form.
 */
export function attachTermAutocomplete(
  input: HTMLInputElement,
  getOntology: () => string,
  onSelect: (term: OntologyTerm, input: HTMLInputElement) => void,
  getRoot: () => string = () => '',
): Autocomplete {
  return Autocomplete.attach(input, {
    minLength: MIN_LENGTH,
    source: async (query: string): Promise<TermItem[]> => {
      const terms = await searchTerms(query.trim(), getOntology(), getRoot());
      if (!terms.length) {
        return [{ label: i18next.t('not-found'), disabled: true }];
      }
      return terms.map(term => ({ label: formatTerm(term), value: term.label, term }));
    },
    onSelect: (item: AutocompleteItem, el: HTMLInputElement) => {
      const term = (item as TermItem).term;
      if (term) {
        onSelect(term, el);
      }
    },
  });
}

export function attachOntologyAutocomplete(
  input: HTMLInputElement,
  onSelect: (ontology: Ontology, input: HTMLInputElement) => void,
): Autocomplete {
  return Autocomplete.attach(input, {
    minLength: 1,
    source: async (query: string): Promise<OntologyItem[]> => {
      const ontologies = await searchOntologies(query.trim());
      if (!ontologies.length) {
        return [{ label: i18next.t('not-found'), disabled: true }];
      }
      return ontologies.map(ontology => ({
        label: `${ontology.prefix} - ${ontology.title}`,
        value: ontology.id,
        ontology,
      }));
    },
    onSelect: (item: AutocompleteItem, el: HTMLInputElement) => {
      const ontology = (item as OntologyItem).ontology;
      if (ontology) {
        onSelect(ontology, el);
      }
    },
  });
}

/**
 * A small link to the term IRI, built from stored metadata only: no request to the ontology service is needed
 */
export function buildIriLink(iri: string, label = ''): HTMLElement {
  const isHttp = /^https?:\/\//i.test(iri);
  const el = document.createElement(isHttp ? 'a' : 'span');
  el.classList.add('smallgray', 'ontology-iri', 'text-break');
  if (el instanceof HTMLAnchorElement) {
    el.href = iri;
    el.target = '_blank';
    el.rel = 'noopener';
  }
  el.title = i18next.t('ontology-term');
  const icon = document.createElement('i');
  icon.classList.add('fas', 'fa-diagram-project', 'fa-fw', 'mr-1');
  icon.setAttribute('aria-hidden', 'true');
  el.append(icon, document.createTextNode(label ? `${label} (${iri})` : iri));
  return el;
}
