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

use Closure;
use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Elabftw\Db;
use Elabftw\Elabftw\FsTools;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Meaning;
use Elabftw\Enums\Scope;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Make\MakeEln;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Comments;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\SigKeys;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Uploads;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Params\BaseQueryParams;
use Elabftw\Params\DisplayParams;
use Elabftw\Storage\Cache\ElabCache;
use Elabftw\Traits\TestsUtilsTrait;
use League\Flysystem\FilesystemOperator;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\InputBag;
use ZipArchive;
use ZipStream\ZipStream;

use function array_column;
use function array_filter;
use function array_map;
use function array_values;
use function basename;
use function bin2hex;
use function in_array;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sort;
use function sprintf;
use function str_starts_with;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Timestamps and signatures survive an export/import, from the web interface (Eln) and from the CLI (TrustedEln)
 */
final class ElnCertificationsTest extends TestCase
{
    use TestsUtilsTrait;

    private const string TIMESTAMPED_AT = '2024-01-02 03:04:05';

    private FilesystemOperator $fs;

    private Users $Sysadmin;

    /** @var list<string> */
    private array $paths = array();

    protected function setUp(): void
    {
        $this->fs = new ElabCache()->getFs();
        $this->Sysadmin = new Users(1, 1);
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            unlink($path);
        }
    }

    public static function importers(): array
    {
        return array('web interface' => array(false), 'cli' => array(true));
    }

    public static function invalidCertifications(): array
    {
        return array(
            'empty dates' => array(static fn(array $ts, array $sig): array => array(self::withValue($ts, 'timestamped_at', ''), self::withValue($sig, 'last_signed_at', ''))),
            'invalid dates' => array(static fn(array $ts, array $sig): array => array(self::withValue($ts, 'timestamped_at', '2024-13-45T00:00:00+00:00'), self::withValue($sig, 'last_signed_at', 'yesterday'))),
            'negative counter' => array(static fn(array $ts, array $sig): array => array(self::withValue($ts, 'timestamped_by', null), self::withValue($sig, 'signature_count', -1))),
            'wrong types' => array(static fn(array $ts, array $sig): array => array(self::withValue($ts, 'timestamped_by', 'person://not-a-reference'), self::withValue($sig, 'signature_count', '2'))),
            'unknown users' => array(static fn(array $ts, array $sig): array => array(self::withValue($ts, 'timestamped_by', array('@id' => 'person://unknown')), self::withValue($sig, 'last_signed_by', array('@id' => 'person://unknown')))),
            'not a json value' => array(static fn(array $ts, array $sig): array => array('yes', 42)),
            'incomplete' => array(static fn(array $ts, array $sig): array => array(array('@type' => '@json', '@value' => array()), self::withValue($sig, 'last_signed_at', null))),
        );
    }

    #[DataProvider('importers')]
    public function testTimestampIsRestored(bool $isTrusted): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        // the certifications do not depend on the export of the permissions
        [$path] = $this->export($Source, includePermissions: false);

        $Target = $this->import($path, $isTrusted);

        $this->assertSame(1, $Target->entityData['timestamped']);
        $this->assertSame(self::TIMESTAMPED_AT, $Target->entityData['timestamped_at']);
        $this->assertSame($Source->entityData['timestampedby'], $Target->entityData['timestampedby']);
        $this->assertSame($this->getImmutableUploadHashes($Source), $this->getImmutableUploadHashes($Target));
        $this->assertImmutableUploadsAreForbidden($Target);
        $this->assertTrue($this->isFoundWithTimestampedFilter($Target));
    }

    #[DataProvider('importers')]
    public function testTimestampedAndSignedEntryIsRestored(bool $isTrusted): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        $this->sign($Source);
        $this->sign($Source);
        $this->addRegularUpload($Source);
        [$path] = $this->export($Source);

        $Target = $this->import($path, $isTrusted);

        // timestamp
        $this->assertSame(1, $Target->entityData['timestamped']);
        $this->assertSame(self::TIMESTAMPED_AT, $Target->entityData['timestamped_at']);
        // signatures: the original ones, nothing signed again
        $this->assertSame(2, $Target->entityData['signature_count']);
        $this->assertSame($Source->entityData['last_signed_at'], $Target->entityData['last_signed_at']);
        $this->assertSame($Source->entityData['last_signed_by'], $Target->entityData['last_signed_by']);
        // one timestamp archive and two signature archives, unchanged, still immutable
        $this->assertCount(3, $this->getImmutableUploadHashes($Target));
        $this->assertSame($this->getImmutableUploadHashes($Source), $this->getImmutableUploadHashes($Target));
        $this->assertImmutableUploadsAreForbidden($Target);
        // the regular file stays a regular file
        $this->assertCount(1, array_filter($this->getUploads($Target), fn(array $upload): bool => $upload['real_name'] === 'regular.zip' && $upload['immutable'] === 0));
        // signature comments keep their text, author and date
        $this->assertSame($this->getImmutableComments($Source), $this->getImmutableComments($Target));
        $this->assertImmutableCommentsAreForbidden($Target);
    }

    public function testWebImportMapsUsersToExistingUsersByEmail(): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        $this->sign($Source);
        [$path, $metadataPath, $crate] = $this->export($Source);
        // on the target instance, the signer is another user with another id, who is not the importer either
        $User = $this->getRegularUserInTeam(1, array($this->getRegularUserInTeam(1)->getUserid()));
        $crate = $this->setSignerEmail($crate, $User->userData['email']);
        $this->replaceMetadata($path, $metadataPath, $crate);

        $Target = $this->import($path, false);

        $this->assertNotSame($Source->entityData['last_signed_by'], $User->getUserid());
        $this->assertSame($User->getUserid(), $Target->entityData['timestampedby']);
        $this->assertSame($User->getUserid(), $Target->entityData['last_signed_by']);
        $this->assertSame(array($User->getUserid()), array_column($this->getImmutableComments($Target), 'userid'));
    }

    public function testCliImportCreatesMissingUsers(): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        $this->sign($Source);
        [$path, $metadataPath, $crate] = $this->export($Source);
        $email = sprintf('signer-%s@example.com', bin2hex(random_bytes(6)));
        $crate = $this->setSignerEmail($crate, $email);
        $this->replaceMetadata($path, $metadataPath, $crate);

        $Target = $this->import($path, true);

        $userid = $this->getUserIdFromEmail($email);
        $this->assertNotSame($Source->entityData['last_signed_by'], $userid);
        $this->assertSame($userid, $Target->entityData['timestampedby']);
        $this->assertSame($userid, $Target->entityData['last_signed_by']);
        $this->assertSame(array($userid), array_column($this->getImmutableComments($Target), 'userid'));
    }

    #[DataProvider('importers')]
    public function testRegularEntryThatLooksCertifiedIsNotCertified(bool $isTrusted): void
    {
        $Source = $this->createExperiment();
        // a timestamp archive and a signature comment added by hand to a regular entry
        $Source->Uploads->create(new CreateUploadFromLocalFile('20240102030405-timestamped.zip', $this->createZip(), 'Timestamp archive by Toto', state: State::Archived));
        new Comments($Source)->postAction(Action::Create, array('comment' => 'Signed by Toto (Approval)'));
        [$path] = $this->export($Source);

        $Target = $this->import($path, $isTrusted);

        $this->assertNotCertified($Target);
        $this->assertSame(array(), $this->getImmutableUploadHashes($Target));
        $this->assertSame(array(), $this->getImmutableComments($Target));
        // the comment is imported like before
        $this->assertStringStartsWith('Imported comment from', new Comments($Target)->readAll()[0]['comment']);
    }

    #[DataProvider('importers')]
    public function testOldCrateWithoutCertificationsIsImported(bool $isTrusted): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        $this->sign($Source);
        [$path, $metadataPath, $crate] = $this->export($Source);
        foreach ($crate['@graph'] as &$node) {
            unset($node[MakeEln::TIMESTAMP_PROPERTY], $node[MakeEln::SIGNATURE_PROPERTY], $node[MakeEln::IS_IMMUTABLE_PROPERTY]);
        }
        unset($node);
        $this->replaceMetadata($path, $metadataPath, $crate);

        $Target = $this->import($path, $isTrusted);

        $this->assertNotCertified($Target);
        $this->assertSame(array(), $this->getImmutableUploadHashes($Target));
        $this->assertSame(array(), $this->getImmutableComments($Target));
    }

    #[DataProvider('invalidCertifications')]
    public function testInvalidCertificationsAreIgnoredWithAWarning(Closure $invalidate): void
    {
        $Source = $this->createExperiment();
        $this->timestamp($Source);
        $this->sign($Source);
        [$path, $metadataPath, $crate] = $this->export($Source);
        $index = $this->getDatasetIndex($crate);
        [$crate['@graph'][$index][MakeEln::TIMESTAMP_PROPERTY], $crate['@graph'][$index][MakeEln::SIGNATURE_PROPERTY]] = $invalidate(
            $crate['@graph'][$index][MakeEln::TIMESTAMP_PROPERTY],
            $crate['@graph'][$index][MakeEln::SIGNATURE_PROPERTY],
        );
        $this->replaceMetadata($path, $metadataPath, $crate);

        foreach (array(false, true) as $isTrusted) {
            $logger = $this->createMock(LoggerInterface::class);
            $logger->expects($this->atLeastOnce())->method('warning');

            $Target = $this->import($path, $isTrusted, $logger);

            $this->assertNotCertified($Target);
            // the immutability of the archives and comments does not depend on the certification information
            $this->assertSame($this->getImmutableUploadHashes($Source), $this->getImmutableUploadHashes($Target));
            $this->assertSame($this->getImmutableComments($Source), $this->getImmutableComments($Target));
        }
    }

    #[DataProvider('importers')]
    public function testInvalidImmutabilityIsIgnoredWithAWarning(bool $isTrusted): void
    {
        $Source = $this->createExperiment();
        $this->sign($Source);
        [$path, $metadataPath, $crate] = $this->export($Source);
        foreach ($crate['@graph'] as &$node) {
            if (($node['@type'] ?? '') === 'File' && ($node[MakeEln::IS_IMMUTABLE_PROPERTY] ?? false) === true) {
                $node[MakeEln::IS_IMMUTABLE_PROPERTY] = 'yes';
            }
            if (($node['@type'] ?? '') === 'Comment') {
                $node['dateCreated'] = '';
            }
        }
        unset($node);
        $this->replaceMetadata($path, $metadataPath, $crate);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('warning');

        $Target = $this->import($path, $isTrusted, $logger);

        // the signature itself is still valid
        $this->assertSame(1, $Target->entityData['signature_count']);
        $this->assertSame(array(), $this->getImmutableUploadHashes($Target));
        $this->assertSame(array(), $this->getImmutableComments($Target));
        $this->assertStringStartsWith('Imported comment from', new Comments($Target)->readAll()[0]['comment']);
    }

    private static function withValue(array $property, string $key, mixed $value): array
    {
        $property['@value'][$key] = $value;
        return $property;
    }

    private function createExperiment(): AbstractEntity
    {
        $Entity = EntityType::Experiments->toInstance($this->Sysadmin);
        // unique, to find it with the search
        $Entity->setId($Entity->create(title: sprintf('Certifications %s', bin2hex(random_bytes(6)))));
        return $Entity;
    }

    /**
     * No timestamp authority can be reached from the tests: store what a timestamp stores
     */
    private function timestamp(AbstractEntity $Entity): void
    {
        $Entity->Uploads->create(
            new CreateUploadFromLocalFile('20240102030405-timestamped.zip', $this->createZip(), 'Timestamp archive by Sysadmin', immutable: 1, state: State::Archived),
            isTimestamp: true,
        );
        $req = Db::getConnection()->prepare('UPDATE experiments SET timestamped = 1, timestampedby = :userid, timestamped_at = :timestamped_at WHERE id = :id');
        $req->bindValue(':userid', $this->Sysadmin->getUserid(), PDO::PARAM_INT);
        $req->bindValue(':timestamped_at', self::TIMESTAMPED_AT);
        $req->bindValue(':id', $Entity->id, PDO::PARAM_INT);
        Db::getConnection()->execute($req);
        $Entity->readOne();
    }

    private function sign(AbstractEntity $Entity): void
    {
        $passphrase = 'correct horse battery staple';
        // a new key, as its passphrase is not known if the user already has one
        new SigKeys($Entity->Users)->postAction(Action::Create, array('passphrase' => $passphrase));
        $Entity->Users->readOne();
        $Entity->patch(Action::Sign, array('passphrase' => $passphrase, 'meaning' => (string) Meaning::Approval->value));
    }

    private function addRegularUpload(AbstractEntity $Entity): void
    {
        $Entity->Uploads->create(new CreateUploadFromLocalFile('regular.zip', $this->createZip()));
    }

    private function createZip(): string
    {
        $path = FsTools::getCacheFile() . '.zip';
        $archive = new ZipArchive();
        $archive->open($path, ZipArchive::CREATE);
        $archive->addFromString('data.json', bin2hex(random_bytes(12)));
        $archive->close();
        return $path;
    }

    private function getUploads(AbstractEntity $Entity): array
    {
        return $Entity->Uploads->readAll(new BaseQueryParams(limit: PHP_INT_MAX, states: array(State::Normal, State::Archived)));
    }

    private function getImmutableUploadHashes(AbstractEntity $Entity): array
    {
        $hashes = array_column(array_filter($this->getUploads($Entity), fn(array $upload): bool => $upload['immutable'] === 1), 'hash');
        sort($hashes);
        return $hashes;
    }

    private function getImmutableComments(AbstractEntity $Entity): array
    {
        return array_values(array_map(
            fn(array $comment): array => array('comment' => $comment['comment'], 'userid' => $comment['userid'], 'created_at' => $comment['created_at']),
            array_filter(new Comments($Entity)->readAll(), fn(array $comment): bool => $comment['immutable'] === 1),
        ));
    }

    private function assertImmutableUploadsAreForbidden(AbstractEntity $Entity): void
    {
        foreach (array_filter($this->getUploads($Entity), fn(array $upload): bool => $upload['immutable'] === 1) as $upload) {
            $this->assertForbidden(fn() => new Uploads($Entity, $upload['id'])->patch(Action::Update, array('comment' => 'changed')));
            $this->assertForbidden(fn() => new Uploads($Entity, $upload['id'])->destroy());
        }
    }

    private function assertImmutableCommentsAreForbidden(AbstractEntity $Entity): void
    {
        $comments = array_filter(new Comments($Entity)->readAll(), fn(array $comment): bool => $comment['immutable'] === 1);
        $this->assertNotEmpty($comments);
        foreach ($comments as $comment) {
            $this->assertForbidden(fn() => new Comments($Entity, $comment['id'])->patch(Action::Update, array('comment' => 'changed')));
            $this->assertForbidden(fn() => new Comments($Entity, $comment['id'])->destroy());
        }
    }

    private function assertForbidden(Closure $action): void
    {
        try {
            $action();
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
            return;
        }
        $this->fail('The action should have been forbidden.');
    }

    private function assertNotCertified(AbstractEntity $Entity): void
    {
        $this->assertSame(0, $Entity->entityData['timestamped']);
        $this->assertNull($Entity->entityData['timestamped_at']);
        $this->assertSame(0, $Entity->entityData['signature_count']);
        $this->assertNull($Entity->entityData['last_signed_by']);
        $this->assertFalse($this->isFoundWithTimestampedFilter($Entity));
    }

    private function isFoundWithTimestampedFilter(AbstractEntity $Entity): bool
    {
        $found = EntityType::Experiments->toInstance($this->Sysadmin)->readAll(new DisplayParams(
            $this->Sysadmin,
            EntityType::Experiments,
            new InputBag(array(
                'q' => sprintf('timestamped:yes title:"%s"', $Entity->entityData['title']),
                'scope' => Scope::Everything->value,
            )),
        ));
        return in_array($Entity->id, array_column($found, 'id'), true);
    }

    private function getDatasetIndex(array $crate): int
    {
        foreach ($crate['@graph'] as $index => $node) {
            if (($node['@type'] ?? '') === 'Dataset' && $node['@id'] !== './' && str_starts_with($node['@id'], './')) {
                return $index;
            }
        }
        $this->fail('No dataset in the crate.');
    }

    /**
     * Give the Person node of the signer another email: the timestamp author and the comments author are the same person
     */
    private function setSignerEmail(array $crate, string $email): array
    {
        $personId = $crate['@graph'][$this->getDatasetIndex($crate)][MakeEln::SIGNATURE_PROPERTY]['@value']['last_signed_by']['@id'];
        foreach ($crate['@graph'] as &$node) {
            if ($node['@id'] === $personId) {
                $node['email'] = $email;
            }
        }
        unset($node);
        return $crate;
    }

    private function export(AbstractEntity $Entity, bool $includePermissions = true): array
    {
        $Entity->readOne();
        $logger = $this->createStub(LoggerInterface::class);
        $Make = new MakeEln($logger, $this->createStub(ZipStream::class), $this->Sysadmin, array($Entity), new Instance2Rors(), new Teams2Rors(1), new Users2Rors(1), CompoundsFactory::getCompounds($this->Sysadmin), includeLinkedEntities: false, includePermissions: $includePermissions);
        $path = tempnam(sys_get_temp_dir(), 'elabftw-eln-certifications-');
        $this->assertIsString($path);
        $this->paths[] = $path;
        $Make->writeToFile($path);
        $metadataPath = basename($Make->getFileName(), '.eln') . '/ro-crate-metadata.json';
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $metadata = $archive->getFromName($metadataPath);
        $this->assertIsString($metadata);
        $archive->close();
        return array($path, $metadataPath, json_decode($metadata, true, 512, JSON_THROW_ON_ERROR));
    }

    private function replaceMetadata(string $path, string $metadataPath, array $crate): void
    {
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $this->assertTrue($archive->addFromString($metadataPath, json_encode($crate, JSON_THROW_ON_ERROR)));
        $this->assertTrue($archive->close());
    }

    private function import(string $path, bool $isTrusted, ?LoggerInterface $logger = null): AbstractEntity
    {
        $logger ??= $this->createStub(LoggerInterface::class);
        $file = new UploadedFile($path, 'certifications.eln', test: true);
        if ($isTrusted) {
            $Admin = new UltraAdmin(team: 1);
            $Import = new TrustedEln($Admin, $Admin, $file, $this->fs, $logger, CompoundsFactory::getCompounds($Admin));
        } else {
            $User = $this->getRegularUserInTeam(1);
            $Import = new Eln($User, $User, $file, $this->fs, $logger, CompoundsFactory::getCompounds($User));
        }
        $Import->import();
        $this->assertSame(1, $Import->getInserted());
        $inserted = new ReflectionProperty(Eln::class, 'insertedEntities')->getValue($Import)[0];
        return $inserted['entity_type']->toInstance($this->Sysadmin, $inserted['id'], bypassReadPermission: true);
    }
}
