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
use PHPUnit\Framework\Attributes\DataProvider;

use function json_decode;
use function json_encode;
use function sprintf;

class MetadataHelpersTest extends \PHPUnit\Framework\TestCase
{
    public function testAdditiveMergePreservesExistingFieldsAndValues(): void
    {
        $existing = '{"custom":{"keep":true},"extra_fields":{"Text":{"type":"text","value":"  keep spaces  "},"Empty":{"value":""},"Zero":{"value":0},"Multi":{"value":[]},"Local":{"value":"local"}}}';
        $template = '{"custom":{"keep":false},"extra_fields":{"Text":{"type":"number","value":"42"},"Empty":{"value":"default"},"Zero":{"value":"42"},"Multi":{"value":"default"},"New":{"type":"text","value":"default"}}}';
        $merged = json_decode(MetadataHelpers::mergeMetadataAdditive($existing, $template), true, 512, JSON_THROW_ON_ERROR);
        $original = json_decode($existing, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($original['custom'], $merged['custom']);
        foreach ($original['extra_fields'] as $name => $field) {
            $this->assertSame($field, $merged['extra_fields'][$name]);
        }
        $this->assertSame(array('type' => 'text', 'value' => 'default'), $merged['extra_fields']['New']);
        $this->assertSame($merged, json_decode(MetadataHelpers::mergeMetadataAdditive(json_encode($merged, JSON_THROW_ON_ERROR), $template), true));
    }

    public function testAdditiveMergeWithNullMetadata(): void
    {
        $template = '{"extra_fields":{"New":{"type":"text","value":"default"}}}';
        $this->assertJsonStringEqualsJsonString($template, MetadataHelpers::mergeMetadataAdditive(null, $template));
    }

    public function testAdditiveMergeRemapsGroupsWithoutChangingExistingGroups(): void
    {
        $existing = '{"elabftw":{"display_main_text":false,"extra_fields_groups":[{"id":1,"name":"Local"},{"id":5,"name":"Shared"}]},"extra_fields":{"Local":{"value":"kept","group_id":1}}}';
        $template = '{"elabftw":{"extra_fields_groups":[{"id":1,"name":"Template"},{"id":2,"name":"Shared"},{"id":3,"name":"Unused"}]},"extra_fields":{"New":{"value":"new","group_id":1},"Second":{"value":"second","group_id":1},"Shared":{"value":"shared","group_id":2},"Undefined":{"value":"undefined","group_id":5}}}';
        $merged = json_decode(MetadataHelpers::mergeMetadataAdditive($existing, $template), true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($merged['elabftw']['display_main_text']);
        $this->assertSame(array(
            array('id' => 1, 'name' => 'Local'),
            array('id' => 5, 'name' => 'Shared'),
            array('id' => 6, 'name' => 'Template'),
        ), $merged['elabftw']['extra_fields_groups']);
        $this->assertSame(1, $merged['extra_fields']['Local']['group_id']);
        $this->assertSame(6, $merged['extra_fields']['New']['group_id']);
        $this->assertSame(6, $merged['extra_fields']['Second']['group_id']);
        $this->assertSame(5, $merged['extra_fields']['Shared']['group_id']);
        $this->assertArrayNotHasKey('group_id', $merged['extra_fields']['Undefined']);
    }

    #[DataProvider('validMetadataMerges')]
    public function testMergeMetadata(?string $source, string $incoming, string $expected): void
    {
        $this->assertJsonStringEqualsJsonString($expected, MetadataHelpers::mergeMetadata($source, $incoming));
    }

    public static function validMetadataMerges(): iterable
    {
        yield 'with empty source' => array(
            null,
            '{"extra_fields":{"Website":{"type":"url","value":"https://example.org"}}}',
            '{"extra_fields":{"Website":{"type":"url","value":"https://example.org"}}}',
        );
        yield 'preserves source schema' => array(
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","units":["g","kg"],"description":"Mass","value":"1"}}}',
            '{"extra_fields":{"Weight":{"type":"text","unit":"kg","description":"Ignored","value":"12,5"}}}',
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","units":["g","kg"],"description":"Mass","value":"12.5"}}}',
        );
        yield 'preserves value labels' => array(
            '{"extra_fields":{"Checks":{"type":"checkbox","allow_multi_values":true,"value_labels":["Calibrated","Reviewed"],"value":["on","off"]}}}',
            '{"extra_fields":{"Checks":{"type":"text","value_labels":["Incoming A","Incoming B"],"value":["on","on"]}}}',
            '{"extra_fields":{"Checks":{"type":"checkbox","allow_multi_values":true,"value_labels":["Calibrated","Reviewed"],"value":["on","on"]}}}',
        );
        yield 'adds new field with incoming schema' => array(
            '{"extra_fields":{"Existing":{"type":"text","value":"old"}}}',
            '{"extra_fields":{"Website":{"type":"url","description":"Homepage","value":"https://example.org"}}}',
            '{"extra_fields":{"Existing":{"type":"text","value":"old"},"Website":{"type":"url","description":"Homepage","value":"https://example.org"}}}',
        );
        yield 'ignores existing field without value' => array(
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"42"}}}',
            '{"extra_fields":{"Weight":{"type":"text","unit":"kg"}}}',
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"42"}}}',
        );
        yield 'normalizes number' => array(
            '{"extra_fields":{"Weight":{"type":"number","value":""}}}',
            '{"extra_fields":{"Weight":{"value":"12,5"}}}',
            '{"extra_fields":{"Weight":{"type":"number","value":"12.5"}}}',
        );
        yield 'accepts valid select option' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":"B"}}}',
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"B"}}}',
        );
        yield 'normalizes multi select' => array(
            '{"extra_fields":{"Choice":{"type":"select","allow_multi_values":true,"options":["A","B","C"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":"A, C"}}}',
            '{"extra_fields":{"Choice":{"type":"select","allow_multi_values":true,"options":["A","B","C"],"value":["A","C"]}}}',
        );
        yield 'normalizes multi text' => array(
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":[]}}}',
            '{"extra_fields":{"Names":{"value":["alpha","beta"]}}}',
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":["alpha","beta"]}}}',
        );
        yield 'wraps multi text scalar without splitting commas' => array(
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":[]}}}',
            '{"extra_fields":{"Names":{"value":"alpha,beta"}}}',
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":["alpha,beta"]}}}',
        );
        yield 'normalizes multi number' => array(
            '{"extra_fields":{"Concentration":{"type":"number","allow_multi_values":true,"value":[]}}}',
            '{"extra_fields":{"Concentration":{"value":["12,5","13.7"]}}}',
            '{"extra_fields":{"Concentration":{"type":"number","allow_multi_values":true,"value":["12.5","13.7"]}}}',
        );
        yield 'normalizes multi compounds' => array(
            '{"extra_fields":{"Components":{"type":"compounds","allow_multi_values":true,"value":[]}}}',
            '{"extra_fields":{"Components":{"value":["12","34"]}}}',
            '{"extra_fields":{"Components":{"type":"compounds","allow_multi_values":true,"value":["12","34"]}}}',
        );
        yield 'normalizes multi checkbox' => array(
            '{"extra_fields":{"Certified":{"type":"checkbox","allow_multi_values":true,"value":[]}}}',
            '{"extra_fields":{"Certified":{"value":["yes","no"]}}}',
            '{"extra_fields":{"Certified":{"type":"checkbox","allow_multi_values":true,"value":["on",""]}}}',
        );
        yield 'normalizes multi radio' => array(
            '{"extra_fields":{"Choice":{"type":"radio","allow_multi_values":true,"options":["A","B","C"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":["A","C"]}}}',
            '{"extra_fields":{"Choice":{"type":"radio","allow_multi_values":true,"options":["A","B","C"],"value":["A","C"]}}}',
        );
        yield 'accepts empty array for multi text' => array(
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":["old"]}}}',
            '{"extra_fields":{"Names":{"value":[]}}}',
            '{"extra_fields":{"Names":{"type":"text","allow_multi_values":true,"value":[]}}}',
        );
        yield 'normalizes multi select array' => array(
            '{"extra_fields":{"Choice":{"type":"select","allow_multi_values":true,"options":["A","B","C"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":["A","C"]}}}',
            '{"extra_fields":{"Choice":{"type":"select","allow_multi_values":true,"options":["A","B","C"],"value":["A","C"]}}}',
        );
        yield 'normalizes empty checkbox' => array(
            '{"extra_fields":{"Certified":{"type":"checkbox","value":"on"}}}',
            '{"extra_fields":{"Certified":{"value":""}}}',
            '{"extra_fields":{"Certified":{"type":"checkbox","value":""}}}',
        );
    }

    public function testMergeMetadataNormalizesDateFormats(): void
    {
        $source = '{"extra_fields":{"Date Received":{"type":"date","value":""}}}';
        $values = array(
            '18.12.2025' => '2025-12-18',
            '18-12-2025' => '2025-12-18',
            '18/12/2025' => '2025-12-18',
            '09/01/2026' => '2026-01-09',
            '2025-12-18' => '2025-12-18',
            'December 18, 2025' => '2025-12-18',
        );

        foreach ($values as $value => $expectedValue) {
            $incoming = json_encode(array(
                'extra_fields' => array(
                    'Date Received' => array('value' => $value),
                ),
            ), JSON_THROW_ON_ERROR);
            $result = json_decode(MetadataHelpers::mergeMetadata($source, $incoming), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame($expectedValue, $result['extra_fields']['Date Received']['value']);
        }
    }

    public function testMergeMetadataNormalizesDateTimeFormats(): void
    {
        $source = '{"extra_fields":{"Modified on":{"type":"datetime-local","value":""}}}';
        $values = array(
            '09.01.2026 19:35' => '2026-01-09T19:35',
            '09-01-2026 19:35' => '2026-01-09T19:35',
            '18/12/2025 19:35' => '2025-12-18T19:35',
            '2026-01-09 19:35' => '2026-01-09T19:35',
            '2026-01-09T19:35' => '2026-01-09T19:35',
            '09.01.2026 19:35:42' => '2026-01-09T19:35:42',
        );

        foreach ($values as $value => $expectedValue) {
            $incoming = json_encode(array(
                'extra_fields' => array(
                    'Modified on' => array('value' => $value),
                ),
            ), JSON_THROW_ON_ERROR);
            $result = json_decode(MetadataHelpers::mergeMetadata($source, $incoming), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame($expectedValue, $result['extra_fields']['Modified on']['value']);
        }
    }

    public function testMergeMetadataRejectsRelativeDate(): void
    {
        $source = '{"extra_fields":{"Date Received":{"type":"date","value":""}}}';
        $incoming = '{"extra_fields":{"Date Received":{"value":"tomorrow"}}}';

        $this->expectException(ImproperActionException::class);
        MetadataHelpers::mergeMetadata($source, $incoming);
    }

    /** @param non-empty-string $message */
    #[DataProvider('invalidMetadataMerges')]
    public function testMergeMetadataRejectsInvalidInput(string $source, string $incoming, string $message): void
    {
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage($message);
        MetadataHelpers::mergeMetadata($source, $incoming);
    }

    public static function invalidMetadataMerges(): iterable
    {
        yield 'invalid date' => array(
            '{"extra_fields":{"Date Received":{"type":"date","value":""}}}',
            '{"extra_fields":{"Date Received":{"value":"31.02.2025"}}}',
            'Metadata field Date Received contains an invalid date.',
        );
        yield 'invalid number' => array(
            '{"extra_fields":{"Weight":{"type":"number","value":""}}}',
            '{"extra_fields":{"Weight":{"value":"100X89"}}}',
            'Metadata field Weight expects a number.',
        );
        yield 'invalid select option' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":"C"}}}',
            'Metadata field Choice contains an invalid option.',
        );
        yield 'multiple values for single text' => array(
            '{"extra_fields":{"Name":{"type":"text","value":"A"}}}',
            '{"extra_fields":{"Name":{"value":["A","B"]}}}',
            'Metadata field Name expects a single value.',
        );
        yield 'empty array for single text' => array(
            '{}',
            '{"extra_fields":{"Name":{"type":"text","value":[]}}}',
            'Metadata field Name expects a single value.',
        );
        yield 'multiple values for single select' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":["A","B"]}}}',
            'Metadata field Choice expects a single value.',
        );
        yield 'invalid extra fields' => array(
            '{}',
            '{"extra_fields":"nope"}',
            'Invalid metadata extra_fields provided.',
        );
        yield 'invalid field' => array(
            '{}',
            '{"extra_fields":{"Nope":"not an array"}}',
            'Invalid metadata field Nope.',
        );
        yield 'invalid JSON' => array(
            '{}',
            '{nope',
            'Invalid metadata JSON provided.',
        );
        yield 'invalid source field' => array(
            '{"extra_fields":{"Nope":"not an array"}}',
            '{"extra_fields":{"Nope":{"value":"test"}}}',
            'Invalid metadata field Nope.',
        );
        yield 'non array JSON' => array(
            'null',
            '{}',
            'Invalid metadata JSON provided.',
        );
        yield 'invalid options' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":"nope","value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":"A"}}}',
            'Metadata field Choice has invalid options.',
        );
    }

    public function testMergeMetadataNormalizesCheckboxTruthyValues(): void
    {
        $source = '{"extra_fields":{"Certified":{"type":"checkbox","value":""}}}';
        $truthyValues = array(
            '1',
            'TRUE',
            'yes',
            'YEP',
            'oui',
            'ouaip',
            'grave',
            'sí',
            'sim',
            'jawohl',
            'sì',
            'da',
            'tak',
            'kyllä',
            'igen',
            'evet',
            'hai',
            'はい',
            '+',
            '✓',
            '✔',
        );

        foreach ($truthyValues as $value) {
            $incoming = json_encode(array(
                'extra_fields' => array(
                    'Certified' => array('value' => $value),
                ),
            ), JSON_THROW_ON_ERROR);
            $result = json_decode(MetadataHelpers::mergeMetadata($source, $incoming), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame('on', $result['extra_fields']['Certified']['value'], sprintf('Expected "%s" to normalize to "on".', $value));
        }
    }

    public function testMergeMetadataNormalizesCheckboxFalsyValues(): void
    {
        $source = '{"extra_fields":{"Certified":{"type":"checkbox","value":"on"}}}';
        $falsyValues = array('0', 'false', 'no', 'off', 'non', 'いいえ', 'whatever');

        foreach ($falsyValues as $value) {
            $incoming = json_encode(array(
                'extra_fields' => array(
                    'Certified' => array('value' => $value),
                ),
            ), JSON_THROW_ON_ERROR);
            $result = json_decode(MetadataHelpers::mergeMetadata($source, $incoming), true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame('', $result['extra_fields']['Certified']['value'], sprintf('Expected "%s" to normalize to an unchecked checkbox.', $value));
        }
    }

    #[DataProvider('validMetadataValuesMerges')]
    public function testMergeMetadataValues(string $source, string $incoming, string $expected): void
    {
        $this->assertJsonStringEqualsJsonString($expected, MetadataHelpers::mergeMetadataValues($source, $incoming));
    }

    public static function validMetadataValuesMerges(): iterable
    {
        yield 'with value only incoming field' => array(
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"1"}}}',
            '{"extra_fields":{"Weight":{"value":"12,5"}}}',
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"12.5"}}}',
        );
        yield 'with compatible schema' => array(
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"1"}}}',
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"2"}}}',
            '{"extra_fields":{"Weight":{"type":"number","unit":"g","value":"2"}}}',
        );
        yield 'keeps existing select options' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":"B"}}}',
            '{"extra_fields":{"Choice":{"type":"select","options":["A","B"],"value":"B"}}}',
        );
        yield 'adds new field' => array(
            '{"extra_fields":{"Existing":{"type":"text","value":"old"}}}',
            '{"extra_fields":{"Website":{"type":"url","value":"https://example.org"}}}',
            '{"extra_fields":{"Existing":{"type":"text","value":"old"},"Website":{"type":"url","value":"https://example.org"}}}',
        );
        yield 'normalizes select multi array' => array(
            '{"extra_fields":{"Choice":{"type":"select-multi","options":["A","B"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":["A","B"]}}}',
            '{"extra_fields":{"Choice":{"type":"select-multi","options":["A","B"],"value":["A","B"]}}}',
        );
        yield 'normalizes select multi string' => array(
            '{"extra_fields":{"Choice":{"type":"select-multi","options":["A","B","C"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":"A, C"}}}',
            '{"extra_fields":{"Choice":{"type":"select-multi","options":["A","B","C"],"value":["A","C"]}}}',
        );
        yield 'accepts numeric options' => array(
            '{"extra_fields":{"Choice":{"type":"select","options":[1,2],"value":"2"}}}',
            '{"extra_fields":{"Choice":{"value":"1"}}}',
            '{"extra_fields":{"Choice":{"type":"select","options":[1,2],"value":"1"}}}',
        );
    }

    /** @param non-empty-string $message */
    #[DataProvider('invalidMetadataValuesMerges')]
    public function testMergeMetadataValuesRejectsInvalidInput(string $source, string $incoming, string $message): void
    {
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage($message);
        MetadataHelpers::mergeMetadataValues($source, $incoming);
    }

    public static function invalidMetadataValuesMerges(): iterable
    {
        yield 'empty array for single text' => array(
            '{}',
            '{"extra_fields":{"Name":{"type":"text","value":[]}}}',
            'Metadata field Name expects a single value.',
        );
        yield 'incompatible type' => array(
            '{"extra_fields":{"Coffee":{"type":"number","unit":"liter","value":"100"}}}',
            '{"extra_fields":{"Coffee":{"type":"date","unit":"liter","value":"100"}}}',
            'Metadata field Coffee has incompatible type.',
        );
        yield 'incompatible unit' => array(
            '{"extra_fields":{"Coffee":{"type":"number","unit":"liter","value":"100"}}}',
            '{"extra_fields":{"Coffee":{"type":"number","unit":"gram","value":"100"}}}',
            'Metadata field Coffee has incompatible unit.',
        );
        yield 'invalid number' => array(
            '{"extra_fields":{"Coffee":{"type":"number","unit":"liter","value":"100"}}}',
            '{"extra_fields":{"Coffee":{"value":"100X89"}}}',
            'Metadata field Coffee expects a number.',
        );
        yield 'invalid select option' => array(
            '{"extra_fields":{"Choice":{"type":"radio","options":["A","B"],"value":"A"}}}',
            '{"extra_fields":{"Choice":{"value":"C"}}}',
            'Metadata field Choice contains an invalid option.',
        );
        yield 'invalid JSON' => array(
            '{}',
            '{nope',
            'Invalid metadata JSON provided.',
        );
        yield 'invalid extra fields' => array(
            '{"extra_fields":"nope"}',
            '{}',
            'Invalid metadata extra_fields provided.',
        );
        yield 'invalid field' => array(
            '{}',
            '{"extra_fields":{"Nope":"not an array"}}',
            'Invalid metadata field Nope.',
        );
        yield 'non scalar option' => array(
            '{"extra_fields":{"Choice":{"type":"select-multi","options":["A"],"value":[]}}}',
            '{"extra_fields":{"Choice":{"value":[["A"]]}}}',
            'Metadata field Choice contains an invalid value.',
        );
    }
}
