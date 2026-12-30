<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use PHPUnit\Framework\Attributes\DataProvider;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Scope;
use Elabftw\Factories\LinksFactory;
use Elabftw\Params\DisplayParams;
use Elabftw\Services\HttpGetter;
use Elabftw\Services\NullFingerprinter;
use Elabftw\Traits\TestsUtilsTrait;
use GuzzleHttp\Client;
use Symfony\Component\HttpFoundation\InputBag;

use function array_column;
use function array_intersect;
use function array_values;
use function bin2hex;
use function json_encode;
use function random_bytes;
use function random_int;
use function strtolower;
use function substr;

class EntitySearchTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    #[DataProvider('entityTypes')]
    public function testCustomFieldValues(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $Entity = $entityType->toInstance($user);
        $suffix = bin2hex(random_bytes(8));
        $title = 'Title' . $suffix;
        $value = 'Catalog' . $suffix;
        $multiValue = 'Selected' . $suffix;
        $ignored = 'Configuration' . $suffix;
        $metadata = json_encode(array('extra_fields' => array(
            'Catalog' => array('type' => 'text', 'value' => $value),
            'Selection' => array(
                'type' => 'select',
                'value' => array('Other', $multiValue),
                'options' => array('Other', $multiValue, $ignored),
                'allow_multi_values' => true,
            ),
            $ignored => array('type' => 'text', 'description' => $ignored, 'value' => ''),
            'Temperature' => array('type' => 'number', 'value' => '37'),
            'Notes' => array('type' => 'text', 'value' => "First line\nMultiline$suffix\tTabbed$suffix"),
        )), JSON_THROW_ON_ERROR);
        $id = $Entity->create(title: $title, metadata: $metadata);
        $Entity->setId($id);

        try {
            $search = static function (string $query) use ($entityType, $user): array {
                // Each request gets a fresh model, as readShow() collects bind values.
                return $entityType->toInstance($user)->readAll(new DisplayParams(
                    $user,
                    $entityType,
                    new InputBag(array('q' => $query, 'scope' => Scope::Everything->value)),
                ));
            };

            foreach (array(
                strtolower($value),
                'Catalog' . substr($suffix, 0, 8),
                $multiValue,
                'Multiline' . $suffix,
                'Tabbed' . $suffix,
                '37',
                $title . ' ' . $value,
                $value . ' ' . $multiValue,
                '"' . $value . '"',
                $value . ' AND title:' . $title,
            ) as $query) {
                $results = $search($query);
                $this->assertContains($id, array_column($results, 'id'), $query);
                foreach ($results as $result) {
                    $this->assertArrayNotHasKey('metadata_search', $result);
                }
            }

            $this->assertNotContains($id, array_column($search($ignored), 'id'));
            $this->assertNotContains($id, array_column($search('!' . $value), 'id'));
            $this->assertArrayNotHasKey('metadata_search', $Entity->readOne());

            $updated = 'Updated' . $suffix;
            $Entity->patch(Action::UpdateMetadataField, array('Catalog' => $updated));
            $this->assertContains($id, array_column($search($updated), 'id'));
            $this->assertNotContains($id, array_column($search($value), 'id'));

            $Entity->patch(Action::Update, array('metadata' => '{}'));
            $this->assertNotContains($id, array_column($search($updated), 'id'));
            $this->assertNotContains($id, array_column($search($multiValue), 'id'));
        } finally {
            $Entity->destroy();
        }
    }

    #[DataProvider('entityTypes')]
    public function testCustomFieldSearchRespectsPermissions(EntityType $entityType): void
    {
        $owner = $this->getUserInTeam(2, admin: 1);
        $reader = $this->getUserInTeam(1);
        $Entity = $entityType->toInstance($owner);
        $value = 'Private' . bin2hex(random_bytes(8));
        $id = $Entity->create(
            canreadBase: BasePermissions::UserOnly,
            metadata: json_encode(array('extra_fields' => array(
                'Catalog' => array('type' => 'text', 'value' => $value),
            )), JSON_THROW_ON_ERROR),
        );
        $Entity->setId($id);

        try {
            $results = $entityType->toInstance($reader)->readAll(new DisplayParams(
                $reader,
                $entityType,
                new InputBag(array('q' => $value, 'scope' => Scope::Everything->value)),
            ));
            $this->assertNotContains($id, array_column($results, 'id'));
        } finally {
            $Entity->destroy();
        }
    }

    // the title matches on a substring, the elabid on a prefix, the body only on whole words or word starts (#7360)
    #[DataProvider('entityTypes')]
    public function testSubstringSearchOnTitlePrefixOnElabid(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $Entity = $entityType->toInstance($user);
        $suffix = bin2hex(random_bytes(8));
        $id = $Entity->create(title: 'Quantum' . $suffix, body: '<p>Entanglement' . $suffix . '</p>');
        $Entity->setId($id);
        $elabid = (string) $Entity->readOne()['elabid'];

        try {
            $search = static function (string $query) use ($entityType, $user): array {
                return array_column($entityType->toInstance($user)->readAll(new DisplayParams(
                    $user,
                    $entityType,
                    new InputBag(array('q' => $query, 'scope' => Scope::Everything->value)),
                )), 'id');
            };
            // middle of the title
            $this->assertContains($id, $search('uantum' . $suffix));
            // full elabid and start of the elabid
            $this->assertContains($id, $search($elabid));
            $this->assertContains($id, $search(substr($elabid, 0, 15)));
            // start of a word in the body
            $this->assertContains($id, $search('Entanglement' . substr($suffix, 0, 8)));
            // middle of a word in the body is not found by the fulltext index
            $this->assertNotContains($id, $search('ntanglement' . $suffix));
        } finally {
            $Entity->destroy();
        }
    }

    // a simple search orders by how well the title matches, not by last change (#7360)
    #[DataProvider('entityTypes')]
    public function testSimpleSearchOrdersByRelevance(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $query = 'Quark' . bin2hex(random_bytes(8));
        // created from best to worst match, so the worst one is the newest and would come first by last change
        $titles = array(
            'exact' => $query,
            'prefix' => $query . ' calibration',
            'containsShort' => 'Old ' . $query,
            'containsLong' => 'A much longer title that mentions ' . $query . ' somewhere',
            'bodyOnly' => 'Unrelated title',
        );
        $ids = array();
        foreach ($titles as $key => $title) {
            $Entity = $entityType->toInstance($user);
            $ids[$key] = $Entity->create(title: $title, body: $key === 'bodyOnly' ? '<p>' . $query . '</p>' : null);
        }

        try {
            $results = array_column($entityType->toInstance($user)->readAll(new DisplayParams(
                $user,
                $entityType,
                new InputBag(array('q' => strtolower($query), 'scope' => Scope::Everything->value)),
            )), 'id');
            $this->assertSame(array_values($ids), array_values(array_intersect($results, $ids)));
        } finally {
            foreach ($ids as $id) {
                $Entity = $entityType->toInstance($user);
                $Entity->setId($id);
                $Entity->destroy();
            }
        }
    }

    // a sample number like 12658384-3 in the body is found whatever its short suffix, and only with that suffix (#7912)
    #[DataProvider('entityTypes')]
    public function testSampleNumberWithShortSuffixInBody(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $sample = (string) random_int(10000000, 99999999);
        $ids = array();
        // no other word of the body starts with the suffix, as that used to be the only way to find the entry
        foreach (array('3', '7') as $suffix) {
            $Entity = $entityType->toInstance($user);
            $ids[$suffix] = $Entity->create(title: 'Turbidity', body: '<p>Sample ' . $sample . '-' . $suffix . ' measured</p>');
        }

        try {
            $search = static function (string $query) use ($entityType, $user): array {
                return array_column($entityType->toInstance($user)->readAll(new DisplayParams(
                    $user,
                    $entityType,
                    new InputBag(array('q' => $query, 'scope' => Scope::Everything->value)),
                )), 'id');
            };
            foreach (array($sample . '-3', '+' . $sample . '-3', $sample . '-3*', '+' . $sample . '-3*') as $query) {
                $results = $search($query);
                $this->assertContains($ids['3'], $results, $query);
                $this->assertNotContains($ids['7'], $results, $query);
            }
            $results = $search($sample . '-7 measured');
            $this->assertContains($ids['7'], $results);
            $this->assertNotContains($ids['3'], $results);
            // the number alone still finds both
            $results = $search($sample);
            $this->assertContains($ids['3'], $results);
            $this->assertContains($ids['7'], $results);
        } finally {
            foreach ($ids as $id) {
                $Entity = $entityType->toInstance($user);
                $Entity->setId($id);
                $Entity->destroy();
            }
        }
    }

    // a CAS number like 81-30-1 must not match an entry with custom_id 81 (#5655)
    #[DataProvider('concreteEntityTypes')]
    public function testCasNumberDoesNotMatchCustomId(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $Entity = $entityType->toInstance($user);
        $id = $Entity->create();
        $Entity->setId($id);
        $customId = random_int(100000, 9999999);
        $Entity->patch(Action::Update, array('custom_id' => $customId));

        try {
            $search = static function (string $query) use ($entityType, $user): array {
                return array_column($entityType->toInstance($user)->readAll(new DisplayParams(
                    $user,
                    $entityType,
                    new InputBag(array('q' => $query, 'scope' => Scope::Everything->value)),
                )), 'id');
            };
            $cas = $customId . '-30-1';
            // simple search
            $this->assertNotContains($id, $search($cas));
            // advanced search
            $this->assertNotContains($id, $search('"' . $cas . '"'));
            // an integer still finds the entry by its custom_id
            $this->assertContains($id, $search((string) $customId));
            $this->assertContains($id, $search('"' . $customId . '"'));
        } finally {
            $Entity->destroy();
        }
    }

    #[DataProvider('entityTypes')]
    public function testCompoundSearchPreservesZeroSuffix(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $Compounds = new Compounds(new HttpGetter(new Client()), $user, new NullFingerprinter(), false);
        $name = 'Compound' . bin2hex(random_bytes(8));
        $compoundId = $Compounds->create(name: $name . '-7');
        $Linked = $entityType->toInstance($user);
        $linkedId = $Linked->create();
        $Linked->setId($linkedId);
        LinksFactory::getCompoundsLinks($Linked, $compoundId)->postAction(Action::Create, array());

        try {
            $search = static function (string $query) use ($entityType, $user): array {
                return array_column($entityType->toInstance($user)->readAll(new DisplayParams(
                    $user,
                    $entityType,
                    new InputBag(array('q' => $query, 'scope' => Scope::Everything->value)),
                )), 'id');
            };
            $this->assertContains($linkedId, $search($name . '-7'));
            $this->assertNotContains($linkedId, $search($name . '-0'));
        } finally {
            $Linked->destroy();
        }
    }

    #[DataProvider('entityTypes')]
    public function testCompoundFilter(EntityType $entityType): void
    {
        $user = $this->getRandomUserInTeam(1, admin: 1);
        $Compounds = new Compounds(new HttpGetter(new Client()), $user, new NullFingerprinter(), false);
        $compoundId = $Compounds->create(name: 'Compound' . bin2hex(random_bytes(8)));
        $Linked = $entityType->toInstance($user);
        $linkedId = $Linked->create();
        $Linked->setId($linkedId);
        LinksFactory::getCompoundsLinks($Linked, $compoundId)->postAction(Action::Create, array());
        $Unlinked = $entityType->toInstance($user);
        $Unlinked->setId($Unlinked->create());

        try {
            $results = $entityType->toInstance($user)->readAll(new DisplayParams(
                $user,
                $entityType,
                new InputBag(array('compound' => $compoundId, 'scope' => Scope::Everything->value)),
            ));
            $this->assertSame(array($linkedId), array_column($results, 'id'));
        } finally {
            $Linked->destroy();
            $Unlinked->destroy();
        }
    }

    #[DataProvider('concreteEntityTypes')]
    public function testCompoundFilterNeedsReadAccessToTheCompound(EntityType $entityType): void
    {
        $owner = $this->getRandomUserInTeam(1, admin: 1);
        $Compounds = new Compounds(new HttpGetter(new Client()), $owner, new NullFingerprinter(), false);
        $compoundId = $Compounds->create(name: 'Private compound' . bin2hex(random_bytes(8)), canreadBase: BasePermissions::UserOnly);
        // an entry everyone can read, linked to a compound only its owner can read
        $Linked = $entityType->toInstance($owner);
        $Linked->setId($Linked->create());
        $Linked->patch(Action::Update, array('canread_base' => BasePermissions::Organization->value));
        LinksFactory::getCompoundsLinks($Linked, $compoundId)->postAction(Action::Create, array());
        $reader = $this->getUserInTeam(2);
        $this->assertNotSame($owner->userid, $reader->userid);

        $search = fn($user): array => array_column($entityType->toInstance($user)->readAll(new DisplayParams(
            $user,
            $entityType,
            new InputBag(array('compound' => $compoundId, 'scope' => Scope::Everything->value)),
        )), 'id');
        try {
            $this->assertSame(array($Linked->id), $search($owner));
            // the entry is readable, but the filter must not reveal its link to the compound
            $this->assertSame(array(), $search($reader));
        } finally {
            $Linked->destroy();
        }
    }
}
