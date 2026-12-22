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

use function _;
use function json_decode;
use function json_encode;
use function strip_tags;
use function substr_count;

class OntologyMetadataTest extends \PHPUnit\Framework\TestCase
{
    private const string NUCLEUS = 'http://purl.obolibrary.org/obo/GO_0005634';

    private const string MITO = 'http://purl.obolibrary.org/obo/GO_0005739';

    private array $controlled = array(
        'type' => 'text',
        'value' => '',
        'value_ontology' => array('ontology' => 'go', 'root_iri' => 'http://purl.obolibrary.org/obo/GO_0005575'),
    );

    private array $select = array(
        'type' => 'select',
        'value' => 'nucleus',
        'options' => array('nucleus', 'mitochondrion', 'other'),
        'option_iris' => array(self::NUCLEUS, self::MITO, ''),
    );

    public function testAnnotationsRenderAsIcons(): void
    {
        $field = array(
            'type' => 'text',
            'field_name_ontology' => array('ontology' => 'go', 'iri' => self::NUCLEUS, 'label' => 'nucleus'),
            'value' => array('mitochondrion', 'other'),
            'value_iri' => array(self::MITO, ''),
        );
        $html = TwigFilters::formatMetadata((string) json_encode(array('extra_fields' => array('Location' => $field))));
        $this->assertStringContainsString('Location', $html);
        $this->assertStringContainsString('mitochondrion', $html);
        $this->assertSame(2, substr_count($html, 'fa-diagram-project'));
        $this->assertStringNotContainsString('nucleus', $html);
        $this->assertStringContainsString('title="' . _('This term is linked to an ontology.') . "\n" . self::NUCLEUS . '"', $html);
        $this->assertStringNotContainsString(self::NUCLEUS, strip_tags($html));
        $this->assertStringContainsString('title="' . _('This term is linked to an ontology.') . "\n" . self::MITO . '"', $html);
        $this->assertStringNotContainsString(self::MITO, strip_tags($html));
    }

    public function testPlainFieldIsNotOntologyBacked(): void
    {
        $this->assertFalse(OntologyMetadata::hasOntologyValues(array('type' => 'text', 'value' => 'a')));
        // a field annotated with a term describing it does not have ontology values
        $this->assertFalse(OntologyMetadata::hasOntologyValues(array('type' => 'number', 'field_name_ontology' => array('iri' => self::NUCLEUS))));
        $this->assertNull(OntologyMetadata::resolveValueIri('f', array('type' => 'text'), 'a', false, null));
    }

    public function testControlledFieldRequiresIri(): void
    {
        $this->assertSame(self::NUCLEUS, OntologyMetadata::resolveValueIri('f', $this->controlled, 'nucleus', true, self::NUCLEUS));
        // emptying the value removes the IRI
        $this->assertNull(OntologyMetadata::resolveValueIri('f', $this->controlled, '', false, null));
        $this->expectException(ImproperActionException::class);
        OntologyMetadata::resolveValueIri('f', $this->controlled, 'free text', false, null);
    }

    public function testControlledFieldRejectsInvalidIri(): void
    {
        $this->expectException(ImproperActionException::class);
        OntologyMetadata::resolveValueIri('f', $this->controlled, 'nucleus', true, 'not an iri');
    }

    public function testControlledMultiValues(): void
    {
        $field = $this->controlled + array('allow_multi_values' => true);
        $this->assertSame(
            array(self::NUCLEUS, '', self::MITO),
            OntologyMetadata::resolveValueIri('f', $field, array('nucleus', '', 'mitochondrion'), true, array(self::NUCLEUS, '', self::MITO)),
        );
        // one IRI per value
        $this->expectException(ImproperActionException::class);
        OntologyMetadata::resolveValueIri('f', $field, array('nucleus', 'mitochondrion'), true, array(self::NUCLEUS));
    }

    public function testSelectDerivesIriFromOptions(): void
    {
        $this->assertSame(self::MITO, OntologyMetadata::resolveValueIri('f', $this->select, 'Mitochondrion', false, null));
        // a plain option has no IRI
        $this->assertNull(OntologyMetadata::resolveValueIri('f', $this->select, 'other', false, null));
        // a provided IRI cannot override the one of the option
        $this->assertSame(self::NUCLEUS, OntologyMetadata::resolveValueIri('f', $this->select, 'nucleus', true, self::MITO));
        $this->assertSame(
            array(self::MITO, ''),
            OntologyMetadata::resolveValueIri('f', $this->select + array('allow_multi_values' => true), array('mitochondrion', 'other'), false, null),
        );
    }

    public function testSyncValueIri(): void
    {
        // a value changed by an import loses the IRI of the previous value
        $field = $this->controlled;
        $field['value'] = 'imported text';
        $this->assertArrayNotHasKey('value_iri', OntologyMetadata::syncValueIri('f', $field, null, 'nucleus', self::NUCLEUS));
        // an unchanged value keeps it
        $field['value'] = 'nucleus';
        $this->assertSame(self::NUCLEUS, OntologyMetadata::syncValueIri('f', $field, null, 'nucleus', self::NUCLEUS)['value_iri']);
        // dropdown: derived from the options
        $select = $this->select;
        $select['value'] = 'mitochondrion';
        $this->assertSame(self::MITO, OntologyMetadata::syncValueIri('f', $select)['value_iri']);
    }

    public function testMergeMetadataValuesKeepsIriInSync(): void
    {
        $template = '{"extra_fields":{"Location":{"type":"select","value":"nucleus","options":["nucleus","mitochondrion"],"option_iris":["' . self::NUCLEUS . '","' . self::MITO . '"],"value_iri":"' . self::NUCLEUS . '"}}}';
        $merged = json_decode(MetadataHelpers::mergeMetadataValues($template, '{"extra_fields":{"Location":{"value":"mitochondrion"}}}'), true);
        $this->assertSame('mitochondrion', $merged['extra_fields']['Location']['value']);
        $this->assertSame(self::MITO, $merged['extra_fields']['Location']['value_iri']);
    }
}
