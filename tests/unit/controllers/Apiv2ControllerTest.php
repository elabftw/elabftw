<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Controllers;

use DateTimeImmutable;
use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\State;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\ApiKeys;
use Elabftw\Models\BodyRevisions;
use Elabftw\Models\Comments;
use Elabftw\Models\Config;
use Elabftw\Models\Experiments;
use Elabftw\Models\Links\Containers2ItemsLinks;
use Elabftw\Models\OntologyProviders;
use Elabftw\Models\Scheduler;
use Elabftw\Models\StorageUnits;
use Elabftw\Models\Tags;
use Elabftw\Models\Uploads;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Storage\Tmp;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_keys;
use function array_column;
use function array_map;
use function array_unique;
use function array_values;
use function basename;
use function dirname;
use function json_decode;
use function json_encode;
use function sprintf;
use function str_replace;

class Apiv2ControllerTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    public function testCanwriteFalse(): void
    {
        $Controller = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create('/api/v2/users', 'POST'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testInvalidEndpoint(): void
    {
        $Controller = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create('/api/v2/supercalifragilisticexpialidocious', 'GET', server: array('AUTHORIZATION' => 'apiKey4Test')));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testGetResponse(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/info/me?limit=12&offset=1&search=wtf', 'GET'));
        $res = $Controller->getResponse();
        $this->assertInstanceOf(JsonResponse::class, $res);
        $this->assertEquals(Response::HTTP_OK, $res->getStatusCode());
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/teams/curent', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_OK, $res->getStatusCode());
    }

    public function testEmptyAndInvalidIntParams(): void
    {
        $user = $this->getRandomUserInTeam(1);
        // an empty value is the same as no value
        $res = new Apiv2Controller($user, Request::create('/api/v2/experiments_templates/?fastq&scope=&limit=&offset=&related=', 'GET'))->getResponse();
        $this->assertSame(Response::HTTP_OK, $res->getStatusCode());
        // an invalid one is an error of the client
        foreach (array('nope', '42') as $scope) {
            $res = new Apiv2Controller($user, Request::create('/api/v2/experiments_templates/?scope=' . $scope, 'GET'))->getResponse();
            $this->assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
        }
    }

    #[TestWith(array('/api/v2/events?category=&eventOwner=&userid=&approver='))]
    #[TestWith(array('/api/v2/extra_fields_keys?limit='))]
    public function testEmptyIntParamsAreIgnored(string $uri): void
    {
        $res = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create($uri, 'GET'))->getResponse();
        $this->assertSame(Response::HTTP_OK, $res->getStatusCode());
    }

    public function testImportWithEmptyOwner(): void
    {
        new Tmp()->getFs()->write('import-empty-owner.csv', "title,body\nImported without an owner,Hello\n");
        $Controller = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create(
            '/api/v2/import',
            Request::METHOD_POST,
            // the clear button of the owner select sends an empty value: the requester is the owner
            array('owner' => '', 'entity_type' => EntityType::Experiments->value, 'canread_base' => '30', 'canwrite_base' => '20'),
            files: array('file' => new UploadedFile(Tmp::getFolder() . '/import-empty-owner.csv', 'import.csv', test: true)),
            server: array('CONTENT_TYPE' => 'multipart/form-data; boundary=test'),
        ));
        $Controller->canWrite = true;
        $this->assertSame(Response::HTTP_CREATED, $Controller->getResponse()->getStatusCode());
    }

    public function testDeleteEntityWithContainers(): void
    {
        $Item = $this->getFreshItem();
        $StorageUnits = new StorageUnits($Item->Users, true);
        $storageId = $StorageUnits->create('Container deletion test');
        new Containers2ItemsLinks($Item, $storageId)->createWithQuantity(1.0, 'mL');

        $hasContainersController = new Apiv2Controller(
            $Item->Users,
            Request::create(sprintf('/api/v2/items/%d/containers?has_any=1', $Item->id)),
        );
        $hasContainersResponse = $hasContainersController->getResponse();
        self::assertSame(
            array('has_containers' => true, 'containers_count' => 1),
            json_decode((string) $hasContainersResponse->getContent(), true),
        );

        $Controller = new Apiv2Controller(
            $Item->Users,
            Request::create(sprintf('/api/v2/items/%d?recursive=1', $Item->id), Request::METHOD_DELETE),
        );
        $Controller->canWrite = true;

        $response = $Controller->getResponse();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame(0, $StorageUnits->countContainers($storageId));
    }

    public function testDeleteNonEntityModel(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $StorageUnits = new StorageUnits($user, true);
        $storageId = $StorageUnits->create('API deletion test');
        $Controller = new Apiv2Controller(
            $user,
            Request::create(
                sprintf('/api/v2/storage_units/%d', $storageId),
                Request::METHOD_DELETE,
            ),
        );
        $Controller->canWrite = true;
        $response = $Controller->getResponse();
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $this->expectException(ResourceNotFoundException::class);
        new StorageUnits($user, true, $storageId)->readOne();
    }

    public function testAnonymousUserCannotQueryUsersEndpoint(): void
    {
        $Controller = new Apiv2Controller(
            new AnonymousUser(1),
            Request::create('/api/v2/users'),
        );

        $res = $Controller->getResponse();

        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertSame('[]', $res->getContent());
    }

    // the restriction does not accidentally block an anonymous user from accessing /api/v2/users/me
    public function testAnonymousUserCanReadOwnProfile(): void
    {
        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create('/api/v2/users/me'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $content = $res->getContent();
        self::assertIsString($content);
        self::assertSame(0, json_decode($content, true)['userid']);
    }

    public function testAnonymousUserCannotWriteEvenWhenCanWriteIsTrue(): void
    {
        $Controller = new Apiv2Controller(
            new AnonymousUser(1),
            Request::create(
                '/api/v2/info',
                'POST',
                server: array('CONTENT_TYPE' => 'application/json'),
                content: '{}',
            ),
        );
        // PHP session requests normally set this to true. Anonymous users must still be read-only.
        $Controller->canWrite = true;

        $res = $Controller->getResponse();

        self::assertSame(Response::HTTP_FORBIDDEN, $res->getStatusCode());
    }

    public function testAnonymousUserCanReadBinaryBranding(): void
    {
        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create('/api/v2/instance/branding/1?format=binary'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertStringStartsWith('image/', (string) $res->headers->get('Content-Type'));
        self::assertNotEmpty($res->getContent());

        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create('/api/v2/instance/branding/1'));
        self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode());
    }

    public function testAnonymousUserCannotReadCompounds(): void
    {
        foreach (array('/api/v2/compounds', '/api/v2/compounds/1') as $uri) {
            $Controller = new Apiv2Controller(
                new AnonymousUser(1),
                Request::create($uri, 'GET'),
            );

            $res = $Controller->getResponse();

            self::assertSame(Response::HTTP_FORBIDDEN, $res->getStatusCode());
        }
    }

    public function testAnonymousUserCannotReadRevisions(): void
    {
        $user = $this->getRandomUserInTeam(1);
        foreach (array(EntityType::Experiments, EntityType::Items) as $entityType) {
            $Entity = $entityType->toInstance($user);
            $Entity->setId($Entity->create(canreadBase: BasePermissions::Full));
            $Entity->patch(Action::Update, array('body' => 'Previous body'));
            $revisionId = new BodyRevisions($Entity)->readAll()[0]['id'];
            $entityUri = sprintf('/%s%d', $Entity->getApiPath(), $Entity->id);

            $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($entityUri));
            self::assertSame(Response::HTTP_OK, $Controller->getResponse()->getStatusCode(), $entityUri);

            foreach (array($entityUri . '/revisions', sprintf('%s/revisions/%d', $entityUri, $revisionId)) as $uri) {
                $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
                self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode(), $uri);

                $Controller = new Apiv2Controller($user, Request::create($uri));
                self::assertSame(Response::HTTP_OK, $Controller->getResponse()->getStatusCode(), $uri);
            }
        }
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAnonymousUserSubmodelAllowlist(EntityType $entityType): void
    {
        $Entity = $entityType->toInstance($this->getRandomUserInTeam(1));
        $Entity->setId($Entity->create(canreadBase: BasePermissions::Full));
        $entityUri = sprintf('/%s%d', $Entity->getApiPath(), $Entity->id);

        foreach (array('comments', 'containers', 'events', 'request_actions', 'revisions', 'not_a_submodel') as $submodel) {
            $uri = sprintf('%s/%s', $entityUri, $submodel);
            $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
            self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode(), $uri);
        }
        // the submodels the entry page shows to anonymous visitors stay readable
        foreach (Apiv2Controller::ANONYMOUS_ENTITY_SUBMODELS as $submodel) {
            $uri = sprintf('%s/%s', $entityUri, $submodel->value);
            $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
            self::assertSame(Response::HTTP_OK, $Controller->getResponse()->getStatusCode(), $uri);
        }
    }

    public function testAnonymousUserCannotReadUserSubmodels(): void
    {
        foreach (array('notifications', 'request_actions', 'sig_keys', 'rors') as $submodel) {
            $uri = sprintf('/api/v2/users/me/%s', $submodel);
            $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
            self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode(), $uri);
        }
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAnonymousUserDoesNotGetCommentsInEntry(EntityType $entityType): void
    {
        $Entity = $entityType->toInstance($this->getRandomUserInTeam(1));
        $Entity->setId($Entity->create(canreadBase: BasePermissions::Full));
        new Comments($Entity)->postAction(Action::Create, array('comment' => 'Team only discussion'));
        $entityUri = sprintf('/%s%d', $Entity->getApiPath(), $Entity->id);

        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($entityUri));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertSame(array(), json_decode((string) $res->getContent(), true)['comments']);
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAnonymousEntryOmitsBookingData(EntityType $entityType): void
    {
        $Entity = $entityType->toInstance($this->getRandomUserInTeam(1));
        $Entity->setId($Entity->create(canreadBase: BasePermissions::Full));
        $authenticated = $Entity->readOne();
        $uri = sprintf('/%s%d', $Entity->getApiPath(), $Entity->id);
        $res = new Apiv2Controller(new AnonymousUser(1), Request::create($uri))->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $anonymous = json_decode((string) $res->getContent(), true);
        foreach (array('events_start', 'events_start_itemid', 'surrounding_bookers') as $key) {
            self::assertArrayHasKey($key, $authenticated);
            self::assertArrayNotHasKey($key, $anonymous);
        }
    }

    #[DataProvider('concreteEntityTypes')]
    public function testAnonymousTagLookupIsScopedToEntry(EntityType $entityType): void
    {
        $User = $this->getRandomUserInTeam(1, admin: 1);
        $PublicEntry = $entityType->toInstance($User);
        $PublicEntry->setId($PublicEntry->create(canreadBase: BasePermissions::Full));
        $OtherEntry = $entityType->toInstance($User);
        $OtherEntry->setId($OtherEntry->create(canreadBase: BasePermissions::UserOnly));
        $tagId = new Tags($OtherEntry)->postAction(Action::Create, array('tag' => 'shared tag'));
        $uri = sprintf('/%s%d/tags/%d', $PublicEntry->getApiPath(), $PublicEntry->id, $tagId);
        $res = new Apiv2Controller(new AnonymousUser(1), Request::create($uri))->getResponse();
        self::assertSame(Response::HTTP_NOT_FOUND, $res->getStatusCode());

        new Tags($PublicEntry)->postAction(Action::Create, array('tag' => 'shared tag'));
        $res = new Apiv2Controller(new AnonymousUser(1), Request::create($uri))->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $tag = json_decode((string) $res->getContent(), true);
        self::assertSame($tagId, $tag['id']);
        self::assertSame('shared tag', $tag['tag']);
        self::assertArrayNotHasKey('item_count', $tag);
    }

    public function testAnonymousUserOnlyGetsNormalUploads(): void
    {
        $Entity = EntityType::Items->toInstance($this->getRandomUserInTeam(1));
        $Entity->setId($Entity->create(canreadBase: BasePermissions::Full));
        $uploadId = $Entity->Uploads->create(new CreateUploadFromLocalFile('deleted.zip', dirname(__DIR__, 2) . '/_data/importable.zip'));
        $Entity->Uploads->setId($uploadId);
        $Entity->Uploads->destroy();
        $uploadsUri = sprintf('/%s%d/uploads', $Entity->getApiPath(), $Entity->id);

        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uploadsUri, parameters: array('state' => '1,2,3')));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertSame(array(), json_decode((string) $res->getContent(), true));

        $uri = sprintf('%s/%d', $uploadsUri, $uploadId);
        $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
        self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode(), $uri);
    }

    public function testCannotReadAnotherTeamsSubmodel(): void
    {
        $Controller = new Apiv2Controller(
            $this->getRandomUserInTeam(2),
            Request::create('/api/v2/teams/1/procurement_requests', 'GET'),
        );

        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testCannotAccessAnotherUsersSubmodel(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller(
            $user,
            Request::create('/api/v2/users/1/uploads', 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
    }

    #[TestWith(array('/api/v2/users/1/rors'), 'RORs')]
    #[TestWith(array('/api/v2/users/1/request_actions'), 'request actions')]
    public function testCannotReadAnotherUsersRestrictedSubmodel(string $path): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller(
            $user,
            Request::create($path, 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_FORBIDDEN, $res->getStatusCode());
    }

    public function testCannotReadRorsOfUserOutsideOfTeam(): void
    {
        $admin = $this->getRandomUserInTeam(2, admin: 1);
        // userid 1 is only in team 1
        $Controller = new Apiv2Controller(
            $admin,
            Request::create('/api/v2/users/1/rors', 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_FORBIDDEN, $res->getStatusCode());
    }

    public function testCanReadOwnRors(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller(
            $user,
            Request::create(sprintf('/api/v2/users/%d/rors', $user->getUserid()), 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
    }

    public function testUserReadsLimitedProfileOfAnotherUser(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller(
            $user,
            Request::create('/api/v2/users/1', 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $json = json_decode((string) $res->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(array('firstname', 'lastname', 'fullname', 'email'), array_keys($json));
        self::assertStringContainsString('***', $json['email']);
    }

    public function testTeamAdminReadsProfileOfTeamMember(): void
    {
        // team 1 Admin is also Sysadmin, so use team 2
        $admin = $this->getRandomUserInTeam(2, admin: 1);
        $user = $this->getRandomUserInTeam(2);
        $json = $this->getUserAs($admin, $user->getUserid());
        self::assertSame($user->getUserid(), $json['userid']);
        self::assertSame($user->userData['email'], $json['email']);
        self::assertArrayNotHasKey('password_hash', $json);
        self::assertArrayNotHasKey('last_login', $json);
    }

    public function testTeamAdminReadsLimitedProfileOutsideOfTeam(): void
    {
        $admin = $this->getRandomUserInTeam(2, admin: 1);
        // userid 1 is only in team 1
        $json = $this->getUserAs($admin, 1);
        self::assertSame(array('firstname', 'lastname', 'fullname', 'email'), array_keys($json));
    }

    public function testSysadminReadsProfileOfAnyUser(): void
    {
        $user = $this->getRandomUserInTeam(2);
        $json = $this->getUserAs(new Users(1, 1), $user->getUserid());
        self::assertSame($user->userData['email'], $json['email']);
        self::assertArrayHasKey('last_login', $json);
        self::assertArrayNotHasKey('password_hash', $json);
    }

    public function testAnonymousUserCannotReadAnotherTeamsSubmodel(): void
    {
        $Controller = new Apiv2Controller(
            new AnonymousUser(1),
            Request::create('/api/v2/teams/2/status', 'GET'),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testAnonymousUserCannotReadSensitiveEndpoints(): void
    {
        $uris = array(
            '/api/v2/users/1',
            '/api/v2/teams/1/teamgroups',
            '/api/v2/teams/1/teamgroups/1',
            '/api/v2/teams/1/status',
            '/api/v2/teams/1/status/1',
            '/api/v2/teams/1/experiments_status',
            '/api/v2/teams/1/experiments_categories',
            '/api/v2/teams/1/resources_categories',
            '/api/v2/teams/1/items_status',
            '/api/v2/unfinished_steps?scope=team',
        );

        foreach ($uris as $uri) {
            $Controller = new Apiv2Controller(
                new AnonymousUser(1),
                Request::create($uri, 'GET'),
            );

            $res = $Controller->getResponse();

            self::assertSame(Response::HTTP_FORBIDDEN, $res->getStatusCode(), $uri);
        }
    }

    public function testCanReadCurrentTeamsSubmodel(): void
    {
        $Controller = new Apiv2Controller(
            $this->getRandomUserInTeam(1),
            Request::create('/api/v2/teams/1/status', 'GET'),
        );

        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
    }

    #[TestWith(array('/api/v2/users/', 'POST', '{'), 'invalid JSON')]
    #[TestWith(array('/api/v2/users/me', 'PATCH', '{"action": "wrong"}'), 'invalid action')]
    public function testBadRequest(string $path, string $method, string $content): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create($path, $method, content: $content));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testGetBinaryFail(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/experiments/?format=binary', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testConfigNotSysadmin(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/config', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_FORBIDDEN, $res->getStatusCode());
    }

    public function testIncorrectContentType(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/users', 'POST', server: array('AUTHORIZATION' => 'apiKey4Test', 'CONTENT_TYPE' => 'not/valid')));
        $Controller->canWrite = true;
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testInvalidHttpMethod(): void
    {
        $Entity = $this->getFreshExperiment();
        $Controller = new Apiv2Controller(
            $Entity->Users,
            Request::create(
                sprintf('/%s%d', $Entity->getApiPath(), $Entity->id),
                'PUT',
                server: array('CONTENT_TYPE' => 'application/json'),
            ),
        );
        $Controller->canWrite = true;
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $res->getStatusCode());
        self::assertSame('GET, POST, DELETE, PATCH', $res->headers->get('Allow'));
    }

    public function testInvalidExtraFieldsKeysType(): void
    {
        // the valid value is "items"
        $Controller = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create('/api/v2/extra_fields_keys?type=item'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
        self::assertStringStartsWith('Invalid type parameter.', json_decode((string) $res->getContent(), true)['message']);
    }

    public function testReadOntologyProviders(): void
    {
        $Controller = new Apiv2Controller($this->getRandomUserInTeam(1), Request::create('/api/v2/ontology_providers'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertIsArray(json_decode((string) $res->getContent(), true));
    }

    public function testOntologyTermsInvalidOntology(): void
    {
        // a provider is needed: none is configured by default
        $sysadmin = new Users(1, 1);
        $id = new OntologyProviders($sysadmin)->postAction(Action::Create, array('name' => 'Invalid ontology test', 'base_url' => 'https://ols.example.org'));
        try {
            // an invalid identifier is a bad request: no remote request is made
            $Controller = new Apiv2Controller(
                $this->getRandomUserInTeam(1),
                Request::create(sprintf('/api/v2/ontology_terms?q=nucleus&ontology=../go&provider=%d', $id)),
            );
            $res = $Controller->getResponse();
            self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
            self::assertStringContainsString('../go', json_decode((string) $res->getContent(), true)['message']);
        } finally {
            new OntologyProviders($sysadmin, $id)->destroy();
        }
    }

    public function testInvalidFormat(): void
    {
        $Entity = $this->getFreshExperiment();
        $Controller = new Apiv2Controller(
            $Entity->Users,
            Request::create(sprintf('/%s%d?format=docx', $Entity->getApiPath(), $Entity->id)),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
        self::assertStringStartsWith('Incorrect value for format parameter.', json_decode((string) $res->getContent(), true)['message']);
    }

    #[DataProvider('provideExportFormats')]
    public function testExportFormats(string $format): void
    {
        $Entity = $this->getFreshExperiment();
        $Controller = new Apiv2Controller(
            $Entity->Users,
            Request::create(sprintf('/%s%d?format=%s', $Entity->getApiPath(), $Entity->id, $format)),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode(), (string) $res->getContent());
    }

    public static function provideExportFormats(): array
    {
        return array(
            'csv' => array('csv'),
            'eln' => array('eln'),
            'pdf' => array('pdf'),
            'pdfa' => array('pdfa'),
            'qrpdf' => array('qrpdf'),
            'zip' => array('zip'),
        );
    }

    public function testPatchEntity(): void
    {
        $Entity = $this->getFreshExperiment();
        $Controller = new Apiv2Controller(
            $Entity->Users,
            Request::create(
                sprintf('/%s%d', $Entity->getApiPath(), $Entity->id),
                'PATCH',
                server: array('CONTENT_TYPE' => 'application/json'),
                content: json_encode(
                    array('title' => 'new title', 'date' => '20191231', 'body' => 'new body', 'metadata' => '{"foo":1}'),
                    JSON_THROW_ON_ERROR,
                ),
            ),
        );
        $Controller->canWrite = true;
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $json = json_decode((string) $res->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('new title', $json['title']);
        self::assertSame('2019-12-31', $json['date']);
        self::assertSame('new body', $json['body']);
        self::assertSame('{"foo": 1}', $json['metadata']);
    }

    public function testPostInvalidActionOnEntity(): void
    {
        $Entity = $this->getFreshExperiment();
        $Controller = new Apiv2Controller(
            $Entity->Users,
            Request::create(
                sprintf('/%s%d', $Entity->getApiPath(), $Entity->id),
                'POST',
                server: array('CONTENT_TYPE' => 'application/json'),
                // a valid action, but not one that can be POSTed to an entity
                content: json_encode(array('action' => Action::Bloxberg->value), JSON_THROW_ON_ERROR),
            ),
        );
        $Controller->canWrite = true;
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
        self::assertSame('Invalid action parameter.', json_decode((string) $res->getContent(), true)['message']);
    }

    public function testGetInstance(): void
    {
        $Controller = new Apiv2Controller(new Users(1, 1), Request::create('/api/v2/instance'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
        self::assertSame('No GET action for this endpoint!', json_decode((string) $res->getContent(), true)['message']);
    }

    public function testGetIdps(): void
    {
        $Controller = new Apiv2Controller(new Users(1, 1), Request::create('/api/v2/idps'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        self::assertIsArray(json_decode((string) $res->getContent(), true));
    }

    public function testCreateApiKeyReturnsRawTokenInLocation(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller(
            $user,
            Request::create(
                '/api/v2/apikeys',
                'POST',
                server: array('CONTENT_TYPE' => 'application/json'),
                content: '{"name": "controller test key", "canwrite": 0}',
            ),
        );
        $Controller->canWrite = true;
        $res = $Controller->getResponse();

        $this->assertSame(Response::HTTP_CREATED, $res->getStatusCode());
        $apiKey = basename((string) $res->headers->get('Location'));
        $this->assertMatchesRegularExpression('/\A[[:xdigit:]]{32}\z/', $apiKey);

        $ApiKeys = new ApiKeys($user);
        $storedKey = $ApiKeys->readFromApiKey($apiKey);
        $ApiKeys->setId((int) $storedKey['id']);
        $this->assertTrue($ApiKeys->destroy());
    }

    public function testGetCompounds(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/compounds', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_OK, $res->getStatusCode());
    }

    public function testGetGhsStatements(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/ghs_statements', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_OK, $res->getStatusCode());
        $this->assertContains('H300', array_column(json_decode((string) $res->getContent(), true), 'code'));
    }

    public function testCompoundGhsStatements(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $send = function (string $uri, string $method, ?string $content = null) use ($user): Response {
            $Controller = new Apiv2Controller($user, Request::create($uri, $method, server: array('CONTENT_TYPE' => 'application/json'), content: $content));
            $Controller->canWrite = true;
            return $Controller->getResponse();
        };
        $res = $send('/api/v2/compounds', 'POST', '{"name": "Controller GHS compound"}');
        $this->assertSame(Response::HTTP_CREATED, $res->getStatusCode());
        $uri = sprintf('/api/v2/compounds/%d/ghs_statements', (int) basename((string) $res->headers->get('Location')));

        $res = $send($uri, 'POST', '{"code": "H225"}');
        $this->assertSame(Response::HTTP_CREATED, $res->getStatusCode());
        $statementId = (int) basename((string) $res->headers->get('Location'));

        $res = $send($uri, 'GET');
        $this->assertSame(Response::HTTP_OK, $res->getStatusCode());
        $this->assertSame(array('H225'), array_column(json_decode((string) $res->getContent(), true), 'code'));

        $res = $send(sprintf('%s/%d', $uri, $statementId), 'GET');
        $this->assertSame('H225', json_decode((string) $res->getContent(), true)['code']);

        $res = $send(sprintf('%s/%d', $uri, $statementId), 'DELETE');
        $this->assertSame(Response::HTTP_NO_CONTENT, $res->getStatusCode());

        $res = $send($uri, 'POST', '{"code": "H999"}');
        $this->assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());

        // compounds have no other submodel
        $res = $send(str_replace('ghs_statements', 'tags', $uri), 'GET');
        $this->assertSame(Response::HTTP_BAD_REQUEST, $res->getStatusCode());
    }

    public function testGetExports(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $Controller = new Apiv2Controller($user, Request::create('/api/v2/exports', 'GET'));
        $res = $Controller->getResponse();
        $this->assertEquals(Response::HTTP_OK, $res->getStatusCode());
    }

    public function testGetDspace(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $controller = new Apiv2Controller($user, Request::create('/api/v2/dspace?action=foo'));
        $Config = Config::getConfig();
        $Config->configArr['dspace_host'] = 'https://example.org';
        $response = $controller->getResponse();
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $content = $response->getContent();
        $this->assertIsString($content);
        $data = json_decode($content, true);
        $this->assertSame(400, $data['code']);
        $this->assertSame(
            'Unknown "action" value. Expected one of: getcollections, gettypes.',
            $data['message']
        );
    }

    public function testAnonymousUserCannotReadEvents(): void
    {
        $Item = $this->getFreshBookableItem(1);
        $Item->patch(Action::Update, array('canread_base' => BasePermissions::Full->value));
        $itemUri = sprintf('/%s%d', $Item->getApiPath(), $Item->id);
        foreach (array($itemUri . '/events', $itemUri . '/events/1') as $uri) {
            $Controller = new Apiv2Controller(new AnonymousUser(1), Request::create($uri));
            self::assertSame(Response::HTTP_FORBIDDEN, $Controller->getResponse()->getStatusCode(), $uri);
        }
    }

    public function testNestedEventsAreScopedToParentItem(): void
    {
        $ItemA = $this->getFreshBookableItem(1);
        $ItemB = $this->getFreshBookableItem(1);
        $start = new DateTimeImmutable('+3 hour')->format('c');
        $end = new DateTimeImmutable('+4 hour')->format('c');
        $eventA = new Scheduler($ItemA)->postAction(Action::Create, array('start' => $start, 'end' => $end, 'title' => 'nested scope A'));
        $eventB = new Scheduler($ItemB)->postAction(Action::Create, array('start' => $start, 'end' => $end, 'title' => 'nested scope B'));

        $Controller = new Apiv2Controller(
            $ItemA->Users,
            Request::create(sprintf('/%s%d/events', $ItemA->getApiPath(), $ItemA->id)),
        );
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        $events = json_decode((string) $res->getContent(), true);
        $ids = array_map('intval', array_column($events, 'id'));
        self::assertContains($eventA, $ids);
        self::assertNotContains($eventB, $ids);
        self::assertSame(array($ItemA->id), array_values(array_unique(array_map('intval', array_column($events, 'item')))));
    }

    public function testNestedEventsCanBeFilteredByOwner(): void
    {
        $Item = $this->getFreshBookableItem(1);
        $start = new DateTimeImmutable('+5 hour')->format('c');
        $end = new DateTimeImmutable('+6 hour')->format('c');
        $eventId = new Scheduler($Item)->postAction(Action::Create, array('start' => $start, 'end' => $end, 'title' => 'nested owner filter'));
        $uri = sprintf('/%s%d/events', $Item->getApiPath(), $Item->id);

        // filtering on the owner keeps the event
        $Controller = new Apiv2Controller($Item->Users, Request::create($uri, 'GET', array('eventOwner' => $Item->Users->userid)));
        $ids = array_map('intval', array_column(json_decode((string) $Controller->getResponse()->getContent(), true), 'id'));
        self::assertContains($eventId, $ids);

        // filtering on another user excludes it
        $Controller = new Apiv2Controller($Item->Users, Request::create($uri, 'GET', array('eventOwner' => $Item->Users->userid + 1)));
        $ids = array_map('intval', array_column(json_decode((string) $Controller->getResponse()->getContent(), true), 'id'));
        self::assertNotContains($eventId, $ids);
    }

    #[TestWith(array(array(), State::Archived))]
    #[TestWith(array(array('action' => 'replace'), State::Archived))]
    #[TestWith(array(array('action' => 'create'), State::Normal))]
    public function testPostFileToExistingUpload(array $params, State $expectedState): void
    {
        $Experiment = $this->getFreshExperiment();
        $filePath = dirname(__DIR__, 2) . '/_data/example.png';
        $oldId = new Uploads($Experiment)->create(new CreateUploadFromLocalFile('old.png', $filePath));

        $newId = $this->postFile($Experiment, sprintf('/%d', $oldId), $params);

        self::assertNotSame($oldId, $newId);
        self::assertSame($expectedState->value, new Uploads($Experiment, $oldId)->uploadData['state']);
        self::assertSame(State::Normal->value, new Uploads($Experiment, $newId)->uploadData['state']);
    }

    public function testPostFileWithoutUploadIdCreates(): void
    {
        $Experiment = $this->getFreshExperiment();
        $firstId = $this->postFile($Experiment);
        $secondId = $this->postFile($Experiment);

        self::assertNotSame($firstId, $secondId);
        self::assertSame(State::Normal->value, new Uploads($Experiment, $firstId)->uploadData['state']);
        self::assertSame(State::Normal->value, new Uploads($Experiment, $secondId)->uploadData['state']);
    }

    private function postFile(Experiments $Experiment, string $uploadPath = '', array $params = array()): int
    {
        // uploaded files are read from the tmp folder
        new Tmp()->getFs()->write('api-upload.txt', 'new content');
        $file = new UploadedFile(Tmp::getFolder() . '/api-upload.txt', 'new.txt', test: true);
        $Controller = new Apiv2Controller(
            $Experiment->Users,
            Request::create(
                sprintf('/api/v2/experiments/%d/uploads%s', $Experiment->id, $uploadPath),
                Request::METHOD_POST,
                $params,
                files: array('file' => $file),
                server: array('CONTENT_TYPE' => 'multipart/form-data'),
            ),
        );
        $Controller->canWrite = true;
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_CREATED, $res->getStatusCode(), (string) $res->getContent());
        return (int) basename((string) $res->headers->get('Location'));
    }

    private function getUserAs(Users $requester, int $userid): array
    {
        $Controller = new Apiv2Controller($requester, Request::create('/api/v2/users/' . $userid, 'GET'));
        $res = $Controller->getResponse();
        self::assertSame(Response::HTTP_OK, $res->getStatusCode());
        return json_decode((string) $res->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
