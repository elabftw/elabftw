<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Exceptions\ImproperActionException;

class OntologyIdentifiersTest extends \PHPUnit\Framework\TestCase
{
    public function testIri(): void
    {
        $this->assertSame('http://purl.obolibrary.org/obo/GO_0005634', OntologyIdentifiers::iri(' http://purl.obolibrary.org/obo/GO_0005634 '));
        $this->assertTrue(OntologyIdentifiers::isValidIri('urn:example:term'));
        $this->assertFalse(OntologyIdentifiers::isValidIri('not an iri'));
        $this->assertFalse(OntologyIdentifiers::isValidIri('http://example.org/<script>'));
        $this->expectException(ImproperActionException::class);
        OntologyIdentifiers::iri('');
    }

    public function testOntologyId(): void
    {
        $this->assertSame('ncbitaxon', OntologyIdentifiers::ontologyId('NCBITaxon'));
        $this->expectException(ImproperActionException::class);
        OntologyIdentifiers::ontologyId('../go');
    }

    public function testBaseUrl(): void
    {
        $this->assertSame('https://www.ebi.ac.uk/ols4', OntologyIdentifiers::baseUrl('https://www.ebi.ac.uk/ols4/'));
        // on-premise services are allowed
        $this->assertSame('http://10.0.0.5:8080', OntologyIdentifiers::baseUrl('http://10.0.0.5:8080'));
    }

    public function testBaseUrlInvalidScheme(): void
    {
        $this->expectException(ImproperActionException::class);
        OntologyIdentifiers::baseUrl('file:///etc/passwd');
    }

    public function testBaseUrlWithQuery(): void
    {
        $this->expectException(ImproperActionException::class);
        OntologyIdentifiers::baseUrl('https://ols.example.org/?a=b');
    }
}
