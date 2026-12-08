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
use function in_array;
use function mb_strlen;
use function parse_url;
use function preg_match;
use function rtrim;
use function sprintf;
use function strtolower;
use function trim;

/**
 * Validation of the identifiers used by ontology-backed custom fields
 */
final class OntologyIdentifiers
{
    public const int MAX_IRI_LENGTH = 2048;

    public const int MAX_BASE_URL_LENGTH = 1024;

    // OLS ontology ids are short lowercase names such as "go", "efo" or "ncbitaxon"
    private const string ONTOLOGY_ID_REGEX = '/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/';

    // an absolute IRI: a scheme then characters that are not whitespace or forbidden delimiters
    private const string IRI_REGEX = '/^[A-Za-z][A-Za-z0-9+.-]*:[^\s<>"{}|\\\\^`]+$/u';

    public static function isValidIri(string $iri): bool
    {
        return mb_strlen($iri) <= self::MAX_IRI_LENGTH && preg_match(self::IRI_REGEX, $iri) === 1;
    }

    public static function iri(string $iri): string
    {
        $iri = trim($iri);
        if (!self::isValidIri($iri)) {
            throw new ImproperActionException(sprintf(_('Invalid ontology term IRI: %s'), $iri));
        }
        return $iri;
    }

    public static function isValidOntologyId(string $id): bool
    {
        return preg_match(self::ONTOLOGY_ID_REGEX, $id) === 1;
    }

    public static function ontologyId(string $id): string
    {
        $id = trim($id);
        if (!self::isValidOntologyId($id)) {
            throw new ImproperActionException(sprintf(_('Invalid ontology identifier: %s'), $id));
        }
        // OLS ontology ids are case-insensitive and always served in lowercase
        return strtolower($id);
    }

    /**
     * Base URL of an OLS4 instance, such as https://www.ebi.ac.uk/ols4
     * Private addresses are allowed on purpose: only a Sysadmin can set it, and on-premise services are supported
     */
    public static function baseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if (mb_strlen($url) > self::MAX_BASE_URL_LENGTH) {
            throw new ImproperActionException(sprintf(_('Input is too long. Maximum length is %d characters.'), self::MAX_BASE_URL_LENGTH));
        }
        $parts = parse_url($url);
        if ($parts === false
            || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)
            || empty($parts['host'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || isset($parts['user'])
        ) {
            throw new ImproperActionException(_('The ontology provider URL must be an http(s) URL without query string, such as https://www.ebi.ac.uk/ols4'));
        }
        return $url;
    }
}
