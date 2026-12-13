<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @author Marcel Bolten <github@marcelbolten.de>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Elabftw;

use Elabftw\Exceptions\ImproperActionException;

use function count;
use function array_column;
use function array_keys;

class MetadataTest extends \PHPUnit\Framework\TestCase
{
    public function testNoMetadata(): void
    {
        $metadata = new Metadata(null);
        $this->assertEmpty($metadata->getExtraFields());
    }

    public function testGetRaw(): void
    {
        $metadata = new Metadata('{"answer": 42, "lucky numbers": [ 3, 10, 12, 21, 29, 42 ]}');
        $this->assertIsString($metadata->getRaw());
    }

    public function testWithExtraFields(): void
    {
        $metadata = new Metadata('{"extra_fields":{"foo":{"type":"text","value":"bar"}}}');
        $this->assertIsArray($metadata->getExtraFields());
    }

    public function testGetGroups(): void
    {
        $metadata = new Metadata('{"elabftw": {"extra_fields_groups": [ { "id": 1, "name": "my group"} ] }}');
        // count default group as well cf. src/classes/Metadata.php -> getGroups()
        $this->assertEquals(2, count($metadata->getGroups()));
        $this->assertEquals(-1, $metadata->getGroups()[-1]['id'], 'The default group id should be -1.');
        $this->assertEquals('Default group', $metadata->getGroups()[-1]['name'], "First group name should be 'Default group'.");
        $this->assertSame(array(-1, 1), array_keys($metadata->getGroups()), 'Groups should be keyed by their id.');
        // groups keep the order in which they are defined, not sorted by id (#7910)
        $metadata = new Metadata('{"elabftw": {"extra_fields_groups": [ { "id": 3, "name": "third"}, { "id": 1, "name": "first"}, { "id": 2, "name": "second"} ] }}');
        $this->assertSame(array('Default group', 'third', 'first', 'second'), array_column($metadata->getGroups(), 'name'));
        // now with missing id (#5369)
        $metadata = new Metadata('{"elabftw": {"extra_fields_groups": [ { "iiid": 1, "name": "my group"}, { "name": "group2"}, { "id": 1, "name": "group3"} ] }}');
        $this->assertEquals(1, count($metadata->getGroups()));
    }

    public function testGetGroupedExtraFields(): void
    {
        $metadata = new Metadata('{"elabftw": {"extra_fields_groups": [ { "id": 1, "name": "my group"} ] }, "extra_fields":{"foo":{"group_id": 1,"value":"bar"}, "nogroup": {"value": ""}}}');
        // default group and "my group"
        $grouped = $metadata->getGroupedExtraFields();
        $this->assertEquals(2, count($grouped));
        $this->assertSame(array('foo'), array_column($grouped[1]['extra_fields'], 'name'));
        $this->assertSame(array('nogroup'), array_column($grouped[-1]['extra_fields'], 'name'));
        // fields land in the group matching their group_id, and the group order is kept (#7910)
        $metadata = new Metadata('{"elabftw": {"extra_fields_groups": [ { "id": 2, "name": "B"}, { "id": 1, "name": "A"} ] }, "extra_fields":{"a":{"group_id": 1,"value":""}, "b": {"group_id": 2, "value": ""}}}');
        $grouped = $metadata->getGroupedExtraFields();
        $this->assertSame(array(-1, 2, 1), array_keys($grouped));
        $this->assertSame(array('b'), array_column($grouped[2]['extra_fields'], 'name'));
        $this->assertSame(array('a'), array_column($grouped[1]['extra_fields'], 'name'));
    }

    public function testBlankValueOnDuplicate(): void
    {
        $json = '{"extra_fields":{"To blank":{"type":"text","value":"some value","position":1,"blank_value_on_duplicate":true}}}';
        $blankedJson = '{"extra_fields":{"To blank":{"type":"text","value":"","position":1,"blank_value_on_duplicate":true}}}';
        $this->assertEquals($blankedJson, (new Metadata($json))->blankExtraFieldsValueOnDuplicate());

        $json = '{"extra_fields":{"To blank":{"type":"text","value":"some value","position":1}}}';
        $this->assertEquals($json, (new Metadata($json))->blankExtraFieldsValueOnDuplicate());

        $json = '{"extra_fields":{"To blank":{"type":"text","allow_multi_values":true,"value":["one","two"],"blank_value_on_duplicate":true}}}';
        $blankedJson = '{"extra_fields":{"To blank":{"type":"text","allow_multi_values":true,"value":[],"blank_value_on_duplicate":true}}}';
        $this->assertEquals($blankedJson, (new Metadata($json))->blankExtraFieldsValueOnDuplicate());

        $this->assertNull((new Metadata(null))->blankExtraFieldsValueOnDuplicate());
    }

    public function testGetExtraFieldsThrowsIfIsNotAnArray(): void
    {
        $invalidJson = '{"extra_fields": "nope"}';
        $metadataJson = new Metadata($invalidJson);
        $this->expectException(ImproperActionException::class);
        $metadataJson->getExtraFields();
    }

    public function testGetExtraFieldsThrowsOnInvalidElements(): void
    {
        $invalidJson = '{"extra_fields":{"YYYYYYYYY": "","XXXXXXXXXXX": {"type": "text","value": "test","group_id": 1,"position": 1,"required": true}}}';
        $metadataJson = new Metadata($invalidJson);
        $this->expectException(ImproperActionException::class);
        $metadataJson->getExtraFields();
    }

    public function testBlankValueOnDuplicateExceptionThrowing(): void
    {
        $invalidJson = '{"extra_fields":{"YYYYYYYYY": "","XXXXXXXXXXX": {"type": "text","value": "test","group_id": 1,"position": 1,"blank_value_on_duplicate": true}}}';
        $metadata = new Metadata($invalidJson);
        $result = $metadata->blankExtraFieldsValueOnDuplicate();
        $this->assertJsonStringEqualsJsonString($invalidJson, $result);
    }
}
