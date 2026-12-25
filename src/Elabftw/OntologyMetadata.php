<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Exceptions\ImproperActionException;

use function _;
use function array_filter;
use function array_is_list;
use function array_key_exists;
use function array_map;
use function array_search;
use function count;
use function is_float;
use function is_int;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function mb_strtolower;
use function sprintf;
use function trim;

/**
 * Ontology annotations of custom fields. They extend the existing extra_fields JSON without changing the other keys:
 *
 * "Origin of replication": {
 *   "type": "text",
 *   "value": "nucleus",
 *   // semantic meaning of the field itself
 *   "field_name_ontology": {"ontology": "so", "iri": "http://purl.obolibrary.org/obo/SO_0000296", "label": "origin_of_replication"},
 *   // values must be terms of this ontology, optionally descendants of root_iri
 *   "value_ontology": {"ontology": "go", "root_iri": "http://purl.obolibrary.org/obo/GO_0005575", "root_label": "cellular_component"},
 *   // IRI of the selected value: a string, or a list index-aligned with "value" for multi-value fields
 *   "value_iri": "http://purl.obolibrary.org/obo/GO_0005634"
 * }
 *
 * Dropdown and radio fields can have "option_iris", index-aligned with "options" (an empty string for a plain option),
 * and their "value_iri" is derived from the selected option.
 */
final class OntologyMetadata
{
    public const string FIELD_TERM = 'field_name_ontology';

    public const string VALUE_ONTOLOGY = 'value_ontology';

    public const string VALUE_IRI = 'value_iri';

    public const string OPTION_IRIS = 'option_iris';

    /**
     * Does the value of this field carry an IRI?
     */
    public static function hasOntologyValues(array $field): bool
    {
        return self::hasValueOntology($field) || self::hasOptionIris($field) || array_key_exists(self::VALUE_IRI, $field);
    }

    public static function hasValueOntology(array $field): bool
    {
        return is_array($field[self::VALUE_ONTOLOGY] ?? null) && !empty($field[self::VALUE_ONTOLOGY]['ontology']);
    }

    public static function hasOptionIris(array $field): bool
    {
        return in_array($field['type'] ?? 'text', array('select', 'radio'), true)
            && is_array($field[self::OPTION_IRIS] ?? null);
    }

    /**
     * Get the IRI(s) to store with a new value, or null if the field must not have a value_iri
     *
     * @param string|int|float|array<string|int|float> $value the already validated and normalized value
     * @param bool $iriProvided whether the request contains a value_iri, which can be null to remove it
     * @return string|array<string>|null
     */
    public static function resolveValueIri(string $name, array $field, string|int|float|array $value, bool $iriProvided, mixed $providedIri): string|array|null
    {
        if (self::isEmptyValue($value)) {
            return null;
        }
        if (self::hasOptionIris($field)) {
            return self::deriveFromOptions($field, $value);
        }
        if (self::hasValueOntology($field)) {
            // values of an ontology-controlled field must be selected from the ontology, not entered as free text
            if (!$iriProvided || $providedIri === null) {
                throw new ImproperActionException(sprintf(_('Metadata field %s only accepts terms selected from the ontology.'), $name));
            }
            return self::checkProvidedIri($name, $value, $providedIri, allowEmpty: false);
        }
        if ($iriProvided && $providedIri !== null) {
            return self::checkProvidedIri($name, $value, $providedIri, allowEmpty: true);
        }
        return null;
    }

    /**
     * Keep value_iri consistent after the value of a field was changed by an import or a template merge
     * Without a matching IRI, it is removed: a free-text value is never reconciled with an ontology term.
     */
    public static function syncValueIri(string $name, array $field, mixed $incomingIri = null, mixed $previousValue = null, mixed $previousIri = null): array
    {
        $value = $field['value'] ?? '';
        // booleans and objects are not values a term can be attached to
        if (!is_array($value) && !is_string($value) && !is_int($value) && !is_float($value)) {
            return $field;
        }
        $iri = null;
        if (!self::isEmptyValue($value)) {
            if (self::hasOptionIris($field)) {
                $iri = self::deriveFromOptions($field, $value);
            } elseif ($incomingIri !== null) {
                $iri = self::checkProvidedIri($name, $value, $incomingIri, allowEmpty: !self::hasValueOntology($field));
            } elseif ($previousIri !== null && $previousValue === $value) {
                $iri = $previousIri;
            }
        }
        if ($iri === null) {
            unset($field[self::VALUE_IRI]);
        } else {
            $field[self::VALUE_IRI] = $iri;
        }
        return $field;
    }

    /**
     * @return string|array<string>|null
     */
    private static function deriveFromOptions(array $field, string|int|float|array $value): string|array|null
    {
        $options = array_map(
            static fn(mixed $option): string => is_scalar($option) ? mb_strtolower(trim((string) $option)) : '',
            is_array($field['options'] ?? null) ? $field['options'] : array(),
        );
        $iris = $field[self::OPTION_IRIS];
        $find = static function (mixed $item) use ($options, $iris): string {
            $index = array_search(mb_strtolower(trim((string) $item)), $options, true);
            $iri = $index === false ? '' : ($iris[$index] ?? '');
            return is_string($iri) && OntologyIdentifiers::isValidIri($iri) ? $iri : '';
        };
        if (is_array($value)) {
            $result = array_map($find, $value);
            // a list of empty strings carries no term
            return array_filter($result) !== array() ? $result : null;
        }
        $iri = $find($value);
        return $iri === '' ? null : $iri;
    }

    /**
     * The IRI has the same shape as the value: a string, or a list with one IRI per value
     * @return string|array<string>
     */
    private static function checkProvidedIri(string $name, string|int|float|array $value, mixed $providedIri, bool $allowEmpty): string|array
    {
        $invalid = new ImproperActionException(sprintf(_('Metadata field %s has an invalid ontology term IRI.'), $name));
        if (is_array($value)) {
            if (!is_array($providedIri) || !array_is_list($providedIri) || count($providedIri) !== count($value)) {
                throw $invalid;
            }
            $result = array();
            foreach ($providedIri as $index => $iri) {
                $result[] = self::checkOneIri($iri, self::isEmptyValue($value[$index]) || $allowEmpty, $invalid);
            }
            return $result;
        }
        if (!is_string($providedIri)) {
            throw $invalid;
        }
        return self::checkOneIri($providedIri, $allowEmpty, $invalid);
    }

    private static function checkOneIri(mixed $iri, bool $allowEmpty, ImproperActionException $invalid): string
    {
        if (!is_string($iri)) {
            throw $invalid;
        }
        $iri = trim($iri);
        if ($iri === '' && $allowEmpty) {
            return '';
        }
        if (!OntologyIdentifiers::isValidIri($iri)) {
            throw $invalid;
        }
        return $iri;
    }

    private static function isEmptyValue(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!self::isEmptyValue($item)) {
                    return false;
                }
            }
            return true;
        }
        return $value === null || trim((string) $value) === '';
    }
}
