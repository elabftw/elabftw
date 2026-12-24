<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Import;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Make\MakeEln;
use Elabftw\Make\MakeTeamEln;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\Users;
use Elabftw\Params\EntityParams;
use Elabftw\Services\BodyRevisionsStore;
use Elabftw\Storage\Cache\ElabCache;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;
use ZipStream\ZipStream;

use function array_column;
use function array_filter;
use function array_map;
use function dirname;
use function end;
use function fclose;
use function fopen;
use function json_decode;
use function iterator_to_array;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Export and import of the body revisions in .eln archives
 */
final class ElnRevisionsTest extends TestCase
{
    use TestsUtilsTrait;

    private Users $source;

    // the requester of the web import, who is not the author of the exported revisions
    private Users $requester;

    protected function setUp(): void
    {
        $this->source = new Users(1, 1);
        $this->requester = $this->getRegularUserInTeam(1, array(1));
    }

    #[DataProvider('entityTypes')]
    public function testWebImportRestoresHistoryAsRequester(EntityType $type): void
    {
        $entity = $this->getEntityWithHistory($type, 'web');
        $target = $this->roundTrip(array($entity), Eln::class)[0];

        $this->assertSame($type, $target->entityType);
        $this->assertSame($this->readBody($entity), $this->readBody($target));
        $restored = $this->readRevisions($target);
        $this->assertSame(array_column($this->readRevisions($entity), 'body'), array_column($restored, 'body'));
        $this->assertSame(array_column($this->readRevisions($entity), 'created_at'), array_column($restored, 'created_at'));
        // a crafted .eln must not attribute revisions to another user of the instance
        foreach ($restored as $revision) {
            $this->assertSame($this->requester->getUserid(), $revision['users_id']);
        }
    }

    #[DataProvider('entityTypes')]
    public function testTrustedImportKeepsOriginalAuthors(EntityType $type): void
    {
        $entity = $this->getEntityWithHistory($type, 'trusted');
        $target = $this->roundTrip(array($entity), TrustedEln::class)[0];

        $this->assertSame($this->readBody($entity), $this->readBody($target));
        $source = $this->readRevisions($entity);
        $restored = $this->readRevisions($target);
        $this->assertSame(array_column($source, 'body'), array_column($restored, 'body'));
        $this->assertSame(array_column($source, 'created_at'), array_column($restored, 'created_at'));
        $this->assertSame(array_column($source, 'users_id'), array_column($restored, 'users_id'));
    }

    /**
     * Each entity gets its own history, in the table of its type, even when another type uses the same id
     */
    public function testSeveralEntitiesKeepTheirOwnHistory(): void
    {
        $entities = array();
        foreach (EntityType::cases() as $type) {
            $entities[] = $this->getEntityWithHistory($type, 'several-' . $type->value);
        }
        $targets = $this->roundTrip($entities, TrustedEln::class);

        $this->assertCount(4, $targets);
        foreach ($targets as $index => $target) {
            $this->assertSame($entities[$index]->entityType, $target->entityType);
            $this->assertSame(array_column($this->readRevisions($entities[$index]), 'body'), array_column($this->readRevisions($target), 'body'));
            $marker = 'several-' . $target->entityType->value;
            foreach (EntityType::cases() as $otherType) {
                if ($otherType === $target->entityType) {
                    continue;
                }
                foreach (new BodyRevisionsStore($otherType)->iterate((int) $target->id) as $revision) {
                    $this->assertFalse(str_contains((string) $revision['body'], $marker));
                }
            }
        }
    }

    public function testRevisionsAreOnlyExportedOnRequest(): void
    {
        $entity = $this->getEntityWithHistory(EntityType::Experiments, 'not-requested');
        $path = $this->export(array($entity), includeRevisions: false);
        try {
            $graph = $this->readGraph($path);
            $this->assertSame(array(), array_filter($graph, static fn(array $node): bool => isset($node[MakeEln::REVISIONS_PROPERTY])));
            $this->assertNotContains('<p>not-requested second</p>', array_column($graph, 'text'));
        } finally {
            unlink($path);
        }
    }

    /**
     * The team export of the command line is made to migrate a team: it keeps the history
     */
    public function testTeamExportIncludesRevisions(): void
    {
        $this->getEntityWithHistory(EntityType::Experiments, 'team-export');
        $path = tempnam(sys_get_temp_dir(), 'revisions-eln-');
        $this->assertIsString($path);
        $stream = fopen($path, 'wb');
        $this->assertIsResource($stream);
        try {
            new MakeTeamEln(
                $this->createStub(LoggerInterface::class),
                new ZipStream(sendHttpHeaders: false, outputStream: $stream),
                1,
                new Instance2Rors(),
                array($this->source->getUserid()),
            )->getStreamZip();
            fclose($stream);
            $graph = $this->readGraph($path);
            $this->assertNotEmpty(array_filter($graph, static fn(array $node): bool => isset($node[MakeEln::REVISIONS_PROPERTY])));
            $this->assertContains('<p>team-export second</p>', array_column($graph, 'text'));
        } finally {
            unlink($path);
        }
    }

    /**
     * Without revisions in the .eln, the import keeps the revisions recorded while importing the body
     */
    public function testArchiveWithoutRevisions(): void
    {
        $Import = $this->getImporter(Eln::class, dirname(__DIR__, 2) . '/_data/single-experiment.eln');
        $Import->import();
        $target = $this->getInserted($Import)[0];

        $revisions = $this->readRevisions($target);
        $latest = end($revisions);
        $this->assertIsArray($latest);
        $this->assertSame($this->readBody($target), $latest['body']);
    }

    /**
     * Invalid revisions are skipped, the others are kept, filtered and sorted by date
     */
    public function testRevisionsFromJsonLd(): void
    {
        $Import = $this->getImporter(Eln::class);
        $author = array('@id' => '#person');
        new ReflectionProperty(Eln::class, 'graph')->setValue($Import, array(
            array('@id' => '#person', 'email' => $this->source->userData['email']),
            array('@id' => '#late', 'dateCreated' => '2024-02-01T10:00:00+00:00', 'text' => '<p>late</p><script>alert(1)</script>', 'author' => $author),
            array('@id' => '#early', 'dateCreated' => '2024-01-01T10:00:00+00:00', 'text' => '# early', 'encodingFormat' => 'text/markdown', 'author' => $author),
            array('@id' => '#no-text', 'dateCreated' => '2024-01-01T10:00:00+00:00'),
            array('@id' => '#bad-date', 'dateCreated' => 'not a date', 'text' => 'bad'),
        ));
        $revisions = new ReflectionMethod(Eln::class, 'revisionsFromJsonLd')->invoke($Import, array(
            array('@id' => '#late'),
            array('@id' => '#early'),
            array('@id' => '#no-text'),
            array('@id' => '#bad-date'),
            array('@id' => '#missing'),
            'not a reference',
        ));

        $this->assertCount(2, $revisions);
        $this->assertSame('2024-01-01 10:00:00', $revisions[0]['created_at']);
        $this->assertSame(BodyContentType::Markdown->value, $revisions[0]['content_type']);
        $this->assertSame(BodyContentType::Html->value, $revisions[1]['content_type']);
        $this->assertStringNotContainsString('<script>', $revisions[1]['body']);
        // the email of the Person node is not used by a web import
        $this->assertSame(array($this->requester->getUserid(), $this->requester->getUserid()), array_column($revisions, 'userid'));
        // nothing usable: no revisions, so the import keeps the current behavior
        $this->assertSame(array(), new ReflectionMethod(Eln::class, 'revisionsFromJsonLd')->invoke($Import, 'not a list'));
    }

    public function testTrustedHistoryAuthor(): void
    {
        $Import = $this->getImporter(TrustedEln::class);
        new ReflectionProperty(Eln::class, 'graph')->setValue($Import, array(
            array('@id' => '#person', 'email' => $this->source->userData['email']),
            array('@id' => '#no-email', 'givenName' => 'Nobody'),
        ));
        $Method = new ReflectionMethod(TrustedEln::class, 'getHistoryAuthor');

        $this->assertSame($this->source->getUserid(), $Method->invoke($Import, array('@id' => '#person'))?->getUserid());
        // the author was deleted on the source instance
        $this->assertNull($Method->invoke($Import, null));
        $this->assertNull($Method->invoke($Import, 'not a reference'));
        // an unknown user that cannot be created must not stop the import
        $this->assertNull($Method->invoke($Import, array('@id' => '#no-email')));
    }

    /**
     * An entity of the given type, with revisions from the past: the dates must survive the round trip
     */
    private function getEntityWithHistory(EntityType $type, string $marker): AbstractEntity
    {
        $entity = $this->getFreshEntityWithGivenUser($type, $this->source);
        foreach (array('first', 'second', 'third') as $version) {
            $entity->update(new EntityParams('body', sprintf('<p>%s %s</p>', $marker, $version)));
        }
        $req = Db::getConnection()->prepare(sprintf(
            'UPDATE %s_body_revisions SET created_at = DATE_SUB(created_at, INTERVAL 1 YEAR) WHERE entity_id = :id',
            $type->value,
        ));
        $req->bindValue(':id', $entity->id);
        $req->execute();
        return $entity;
    }

    /**
     * @param list<AbstractEntity> $entities
     * @param class-string<Eln> $importer
     * @return list<AbstractEntity> the imported entities, in the same order
     */
    private function roundTrip(array $entities, string $importer): array
    {
        $path = $this->export($entities, includeRevisions: true);
        try {
            $Import = $this->getImporter($importer, $path);
            $Import->import();
            return $this->getInserted($Import);
        } finally {
            unlink($path);
        }
    }

    private function export(array $entities, bool $includeRevisions): string
    {
        $path = tempnam(sys_get_temp_dir(), 'revisions-eln-');
        $this->assertIsString($path);
        new MakeEln(
            $this->createStub(LoggerInterface::class),
            $this->createStub(ZipStream::class),
            $this->source,
            $entities,
            new Instance2Rors(),
            new Teams2Rors(1),
            new Users2Rors(1),
            CompoundsFactory::getCompounds($this->source),
            includeLinkedEntities: false,
            includeRevisions: $includeRevisions,
        )->writeToFile($path);
        return $path;
    }

    private function readGraph(string $path): array
    {
        $Zip = new ZipArchive();
        $Zip->open($path);
        for ($index = 0; $index < $Zip->numFiles; $index++) {
            if (str_ends_with((string) $Zip->getNameIndex($index), '/ro-crate-metadata.json')) {
                return json_decode((string) $Zip->getFromIndex($index), true, 512, JSON_THROW_ON_ERROR)['@graph'];
            }
        }
        $this->fail('No ro-crate-metadata.json in the archive');
    }

    private function readBody(AbstractEntity $entity): string
    {
        return (string) $entity->readOne()['body'];
    }

    /**
     * @param class-string<Eln> $importer
     */
    private function getImporter(string $importer, string $path = ''): Eln
    {
        return new $importer(
            $this->requester,
            $this->requester,
            new UploadedFile($path === '' ? dirname(__DIR__, 2) . '/_data/single-experiment.eln' : $path, 'revisions.eln', test: true),
            new ElabCache()->getFs(),
            $this->createStub(LoggerInterface::class),
            CompoundsFactory::getCompounds($this->requester),
        );
    }

    /**
     * @return list<AbstractEntity>
     */
    private function getInserted(Eln $Import): array
    {
        $inserted = new ReflectionProperty(Eln::class, 'insertedEntities')->getValue($Import);
        $this->assertIsList($inserted);
        return array_map(
            fn(array $entity): AbstractEntity => $entity['entity_type']->toInstance($this->requester, $entity['id'], true),
            $inserted,
        );
    }

    /**
     * @return list<array{body: ?string, created_at: string, users_id: ?int}> in the order they were recorded
     */
    private function readRevisions(AbstractEntity $entity): array
    {
        return array_map(
            static fn(array $revision): array => array(
                'body' => $revision['body'],
                'created_at' => $revision['created_at'],
                'users_id' => $revision['users_id'],
            ),
            iterator_to_array(new BodyRevisionsStore($entity->entityType)->iterate((int) $entity->id), false),
        );
    }
}
