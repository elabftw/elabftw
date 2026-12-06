<?php

declare(strict_types=1);
/**
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use ArrayAccess;
use Defuse\Crypto\Crypto;
use Defuse\Crypto\Key;
use Elabftw\Elabftw\Env;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\InvenioRdmAction;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Users\Users;
use Elabftw\Params\UserParams;
use Elabftw\Services\HttpGetter;
use Elabftw\Traits\TestsUtilsTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Symfony\Component\HttpFoundation\InputBag;

use function array_merge;
use function json_decode;
use function json_encode;

class InvenioRdmTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Users $requester;

    /** @var array<int, array>|ArrayAccess<int, array> */
    private array|ArrayAccess $history = array();

    protected function setUp(): void
    {
        $this->requester = new Users(1, 1);
        $this->requester->userData['inveniordm_token'] = Crypto::encrypt('secret-token', Key::loadFromAsciiSafeString(Env::asString('SECRET_KEY')));
    }

    public function testGetApiPath(): void
    {
        $this->assertSame('api/v2/inveniordm/', $this->getInvenio(array())->getApiPath());
    }

    public function testEmptyHostThrows(): void
    {
        $this->expectException(ImproperActionException::class);
        new InvenioRdm($this->requester, new HttpGetter(new Client()), '');
    }

    public function testReadAllGetCommunities(): void
    {
        $body = array('hits' => array('hits' => array(array('id' => 'c1'))));
        $invenio = $this->getInvenio(array(new Response(200, array(), json_encode($body) ?: '{}')));
        $q = $invenio->getQueryParams(new InputBag(array('action' => InvenioRdmAction::GetCommunities->value)));
        $this->assertSame($body, $invenio->readAll($q));
        // only the communities of the user, not every community of the instance
        $this->assertSame('/api/user/communities', $this->history[0]['request']->getUri()->getPath());
    }

    public function testReadAllUnknownActionThrows(): void
    {
        $invenio = $this->getInvenio(array());
        $q = $invenio->getQueryParams(new InputBag(array('action' => 'nope')));
        $this->expectException(ImproperActionException::class);
        $invenio->readAll($q);
    }

    public function testMissingTokenThrows(): void
    {
        $this->requester->userData['inveniordm_token'] = '';
        $invenio = $this->getInvenio(array());
        $q = $invenio->getQueryParams(new InputBag(array('action' => InvenioRdmAction::GetLicenses->value)));
        $this->expectException(ImproperActionException::class);
        $invenio->readAll($q);
    }

    public function testPostActionThrows(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->getInvenio(array())->postAction(Action::Create, array());
    }

    public function testPatchWithoutEntityThrows(): void
    {
        $this->expectException(ImproperActionException::class);
        $this->getInvenio(array())->patch(Action::Create, array());
    }

    public function testPatchCreatesDraftAndUploadsFile(): void
    {
        $invenio = $this->getInvenio(array(
            new Response(201, array(), json_encode(array('id' => 'abc-123')) ?: '{}'), // create draft
            new Response(201), // init file upload
            new Response(200), // upload content
            new Response(200), // commit
        ));
        $experiment = $this->getFreshExperiment();
        $res = $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
        $this->assertSame('abc-123', $res['id']);
        $this->assertSame('https://invenio.example.org/uploads/abc-123', $res['draftUrl']);
    }

    public function testPatchSendsValidCreatorAndCommunityReview(): void
    {
        $invenio = $this->getInvenio(array(
            new Response(201, array(), json_encode(array('id' => 'abc-123')) ?: '{}'), // create draft
            new Response(200), // community review request
            new Response(201), // init file upload
            new Response(200), // upload content
            new Response(200), // commit
        ));
        $experiment = $this->getFreshExperiment();
        $invenio->patch(Action::Create, $this->getValidParams($experiment->id, array('community' => 'comm-1')));
        $draft = json_decode((string) $this->history[0]['request']->getBody(), true);
        $creator = $draft['metadata']['creators'][0]['person_or_org'];
        $this->assertNotEmpty($creator['family_name']);
        $this->assertArrayNotHasKey('parent', $draft);
        $review = $this->history[1]['request'];
        $this->assertSame('PUT', $review->getMethod());
        $this->assertStringEndsWith('records/abc-123/draft/review', (string) $review->getUri());
        $this->assertSame(array('receiver' => array('community' => 'comm-1'), 'type' => 'community-submission'), json_decode((string) $review->getBody(), true));
    }

    public function testFailedUploadDeletesDraft(): void
    {
        $invenio = $this->getInvenio(array(
            new Response(201, array(), json_encode(array('id' => 'abc-123')) ?: '{}'), // create draft
            new Response(201), // init file upload
            new Response(500), // upload content fails
            new Response(204), // delete draft
        ));
        $experiment = $this->getFreshExperiment();
        try {
            $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
            $this->fail('Expected an exception');
        } catch (ImproperActionException $e) {
            $this->assertStringContainsString('500', $e->getMessage());
        }
        $cleanup = $this->history[3]['request'];
        $this->assertSame('DELETE', $cleanup->getMethod());
        $this->assertStringEndsWith('records/abc-123/draft', (string) $cleanup->getUri());
    }

    public function testValidationErrorIsReadable(): void
    {
        $body = array(
            'status' => 400,
            'message' => 'A validation error occurred.',
            'errors' => array(array('field' => 'metadata.title', 'messages' => array('Missing data for required field.'))),
        );
        $invenio = $this->getInvenio(array(new Response(400, array(), json_encode($body) ?: '{}')));
        $experiment = $this->getFreshExperiment();
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('metadata.title: Missing data for required field.');
        $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
    }

    public function testRejectedTokenIsReported(): void
    {
        $invenio = $this->getInvenio(array(new Response(403, array(), '{}')));
        $q = $invenio->getQueryParams(new InputBag(array('action' => InvenioRdmAction::GetLicenses->value)));
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('API token');
        $invenio->readAll($q);
    }

    public function testImpersonatorCannotUseToken(): void
    {
        $this->requester->impersonatorId = 2;
        $invenio = $this->getInvenio(array());
        $q = $invenio->getQueryParams(new InputBag(array('action' => InvenioRdmAction::GetLicenses->value)));
        $this->expectException(ForbiddenException::class);
        $invenio->readAll($q);
    }

    public function testListRequestsAskForAllHits(): void
    {
        $invenio = $this->getInvenio(array(new Response(200, array(), '{}')));
        $invenio->readAll($invenio->getQueryParams(new InputBag(array('action' => InvenioRdmAction::GetLicenses->value))));
        $this->assertStringContainsString('size=1000', $this->history[0]['request']->getUri()->getQuery());
    }

    public function testPatchWithoutRecordIdThrows(): void
    {
        $invenio = $this->getInvenio(array(new Response(201, array(), '{}')));
        $experiment = $this->getFreshExperiment();
        $this->expectException(ImproperActionException::class);
        $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
    }

    public function testPatchWithMissingRequiredFieldThrows(): void
    {
        $invenio = $this->getInvenio(array());
        $experiment = $this->getFreshExperiment();
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('license');
        $invenio->patch(Action::Create, $this->getValidParams($experiment->id, array('license' => '')));
    }

    public function testHostWithApiSuffixIsAccepted(): void
    {
        $invenio = $this->getInvenio(array(
            new Response(201, array(), json_encode(array('id' => 'abc-123')) ?: '{}'), // create draft
            new Response(201), // init file upload
            new Response(200), // upload content
            new Response(200), // commit
        ), 'https://invenio.example.org/api/');
        $experiment = $this->getFreshExperiment();
        $res = $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
        $this->assertSame('https://invenio.example.org/api/records', (string) $this->history[0]['request']->getUri());
        $this->assertSame('https://invenio.example.org/uploads/abc-123', $res['draftUrl']);
    }

    public function testCreatorIncludesOrcid(): void
    {
        $this->requester->update(new UserParams('orcid', '0000-0002-1825-0097'));
        $invenio = $this->getInvenio(array(
            new Response(201, array(), json_encode(array('id' => 'abc-123')) ?: '{}'), // create draft
            new Response(201), // init file upload
            new Response(200), // upload content
            new Response(200), // commit
        ));
        $experiment = $this->getFreshExperiment();
        try {
            $invenio->patch(Action::Create, $this->getValidParams($experiment->id));
        } finally {
            $this->requester->update(new UserParams('orcid', null));
        }
        $draft = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame(
            array(array('scheme' => 'orcid', 'identifier' => '0000-0002-1825-0097')),
            $draft['metadata']['creators'][0]['person_or_org']['identifiers'],
        );
    }

    private function getValidParams(int $id, array $extra = array()): array
    {
        return array_merge(array(
            'title' => 'Test',
            'description' => 'A description',
            'resource_type' => 'dataset',
            'license' => 'cc-by-4.0',
            'entity' => array('type' => EntityType::Experiments->value, 'id' => $id),
        ), $extra);
    }

    private function getInvenio(array $responses, string $host = 'https://invenio.example.org/'): InvenioRdm
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $client = new Client(array('handler' => $stack));
        return new InvenioRdm($this->requester, new HttpGetter($client), $host);
    }
}
