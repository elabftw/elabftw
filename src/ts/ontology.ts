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
import type { OntologyTermRef } from './metadataInterfaces';
import i18next from './i18n';

// normalized term, as returned by api/v2/ontology_terms
export interface OntologyTerm extends OntologyTermRef {
  provider_name?: string;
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

interface TermFilters {
  ontology?: string;
  root?: string;
  provider?: string;
}

const SEARCH_LIMIT = 20;

function searchParams(query: string, filters: TermFilters): Record<string, string> {
  const params: Record<string, string> = { q: query.trim(), limit: String(SEARCH_LIMIT) };
  for (const [key, value] of Object.entries(filters)) {
    if (value) {
      params[key] = value;
    }
  }
  return params;
}

// a disabled suggestion, so an empty result is not mistaken for a pending search
function notFound(): AutocompleteItem[] {
  return [{ label: i18next.t('not-found'), disabled: true }];
}

// only http(s) IRIs can be opened in a browser
export function isHttpIri(iri: string): boolean {
  return /^https?:\/\//i.test(iri);
}

export function ontologyTitle(iri: string): string {
  return iri ? `${i18next.t('ontology-linked')}\n${iri}` : i18next.t('ontology-term');
}

export function ontologyIcon(...classes: string[]): HTMLElement {
  const icon = document.createElement('i');
  icon.classList.add('fas', 'fa-diagram-project', ...classes);
  return icon;
}

export function formatTerm(term: OntologyTerm): string {
  const identifier = term.obo_id || term.short_form;
  const ontology = term.ontology_prefix || term.ontology;
  const source = [ontology, term.provider_name].filter(Boolean).join(' · ');
  return `${term.label}${source ? ` [${source}]` : ''}${identifier ? ` (${identifier})` : ''}`;
}

// Read filters at search time. A change to a dependent control cancels pending suggestions.
export function attachTermAutocomplete(
  input: HTMLInputElement,
  getFilters: () => TermFilters,
  onSelect: (term: OntologyTerm) => void,
  dependencies: HTMLElement[] = [],
): Autocomplete {
  return Autocomplete.attach(input, {
    minLength: 2,
    dependencies,
    source: async (query: string) => {
      const terms = await ApiC.getJson<OntologyTerm[]>(Model.OntologyTerms, searchParams(query, getFilters()));
      if (!terms.length) {
        return notFound();
      }
      return terms.map(term => ({ label: formatTerm(term), value: term.label, term }));
    },
    onSelect: (item: AutocompleteItem & { term?: OntologyTerm }) => {
      if (item.term) {
        onSelect(item.term);
      }
    },
  });
}

export function attachOntologyAutocomplete(
  input: HTMLInputElement,
  provider: HTMLSelectElement,
  onSelect?: () => void,
): void {
  Autocomplete.attach(input, {
    minLength: 1,
    dependencies: [provider],
    source: async (query: string) => {
      const params = searchParams(query, { provider: provider.value });
      const ontologies = await ApiC.getJson<Ontology[]>(Model.Ontologies, params);
      if (!ontologies.length) {
        return notFound();
      }
      return ontologies.map(ontology => ({
        label: `${ontology.prefix} - ${ontology.title}`,
        value: ontology.id,
      }));
    },
    onSelect,
  });
}

/**
 * A small link to the term IRI, built from stored metadata only: no request to the ontology service is needed
 */
export function buildIriLink(iri: string): HTMLElement {
  const el = document.createElement(isHttpIri(iri) ? 'a' : 'span');
  el.classList.add('smallgray', 'ontology-iri', 'ml-1');
  if (el instanceof HTMLAnchorElement) {
    el.href = iri;
    el.target = '_blank';
    el.rel = 'noopener';
  }
  el.title = ontologyTitle(iri);
  el.setAttribute('aria-label', el.title);
  const icon = ontologyIcon('fa-fw');
  icon.setAttribute('aria-hidden', 'true');
  el.append(icon);
  return el;
}
