<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @author Karl Krägelin
 * @copyright 2025 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
declare(strict_types=1);

namespace Elabftw\Models;

use Defuse\Crypto\Crypto;
use Defuse\Crypto\Key;
use Elabftw\Elabftw\App;
use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\Tools;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\InvenioRdmAction;
use Elabftw\Enums\Storage;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Make\MakeEln;
use Elabftw\Models\Users\Users;
use Elabftw\Params\Guard;
use Elabftw\Services\HttpGetter;
use GuzzleHttp\Exception\RequestException;
use Override;
use Throwable;
use ZipStream\ZipStream;

use function array_column;
use function date;
use function fopen;
use function implode;
use function is_array;
use function json_decode;
use function preg_replace;
use function rtrim;
use function sprintf;
use function _;

/**
 * Connect with an InvenioRDM repository
 * https://inveniordm.docs.cern.ch/
 */
final class InvenioRdm extends AbstractRest
{
    private const int LIST_SIZE = 1000;

    // web root of the instance, used to link to the draft
    private string $baseUrl;

    // REST API root, with a trailing slash
    private string $host;

    private ?string $bearerToken = null;

    public function __construct(
        private readonly Users $requester,
        private readonly HttpGetter $httpGetter,
        string $host,
    ) {
        parent::__construct();
        $this->baseUrl = $this->normalizeBaseUrl($host);
        $this->host = $this->baseUrl . '/api/';
    }

    #[Override]
    public function getApiPath(): string
    {
        return 'api/v2/inveniordm/';
    }

    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $action = InvenioRdmAction::tryFrom($queryParams?->getQuery()->getString('action') ?? '')
            ?? throw new ImproperActionException(
                sprintf('Unknown "action" value. Expected one of: %s.', implode(', ', array_column(InvenioRdmAction::cases(), 'value')))
            );
        try {
            return match ($action) {
                InvenioRdmAction::GetCommunities  => $this->getCommunities(),
                InvenioRdmAction::GetResourceTypes => $this->getResourceTypes(),
                InvenioRdmAction::GetLicenses     => $this->getLicenses(),
            };
        } catch (RequestException $e) {
            throw $this->toImproperAction($e);
        }
    }

    /**
     * Full export flow: create draft → announce file → upload → commit
     */
    #[Override]
    public function patch(Action $action, array $params): array
    {
        if (!isset($params['entity']['type'], $params['entity']['id'])) {
            throw new ImproperActionException('Missing entity type or id for InvenioRDM export.');
        }
        $entityType = EntityType::tryFrom((string) $params['entity']['type'])
            ?? throw new ImproperActionException('Invalid value for entity.type');
        $entity = $entityType->toInstance($this->requester, (int) $params['entity']['id']);
        // validates the required fields, before anything is sent to the repository
        $metadata = $this->buildMetadata($params, $entity);

        // fail early on a missing token, before building the archive
        $this->getBearerToken();
        $filename = sprintf('export-elabftw-%s.eln', date('Y-m-d_H-i-s'));
        $storage = Storage::EXPORTS->getStorage();
        // getFs() registers the s3:// stream wrapper, so it must run before the archive is written
        $fs = $storage->getFs();
        $tmpFileName = Tools::getUuidv4();
        try {
            // build the archive before contacting the repository: a local failure must not leave a draft behind
            $this->writeEln($entity, $storage->getAbsoluteUri($tmpFileName));
            $recordId = $this->createDraftWithFile($metadata, $params, $filename, $storage->getAbsoluteUri($tmpFileName));
        } catch (RequestException $e) {
            throw $this->toImproperAction($e);
        } finally {
            // the adapter is rooted at the storage folder, so it expects the relative key
            $fs->delete($tmpFileName);
        }

        $draftUrl = sprintf('%s/uploads/%s', $this->baseUrl, $recordId);
        return array('id' => $recordId, 'draftUrl' => $draftUrl);
    }

    /**
     * The configured host is the web root, but a pasted API URL (ending in /api) is accepted too
     */
    private function normalizeBaseUrl(string $host): string
    {
        $host = preg_replace('#/api/?$#', '', rtrim($host, '/')) ?? '';
        if ($host === '') {
            throw new ImproperActionException('InvenioRDM host is not configured. Contact your system administrator.');
        }
        return $host;
    }

    private function getBearerToken(): string
    {
        if ($this->bearerToken !== null) {
            return $this->bearerToken;
        }
        // the token acts on the user's InvenioRDM account, which an impersonator has no business doing
        if ($this->requester->impersonatorId !== null) {
            throw new ForbiddenException(_('The InvenioRDM export is not available while impersonating a user.'));
        }
        $encrypted = $this->requester->userData['inveniordm_token'] ?? '';
        if (empty($encrypted)) {
            throw new ImproperActionException(_('InvenioRDM API token is not configured. Please add your personal token in your user preferences.'));
        }
        $this->bearerToken = Crypto::decrypt($encrypted, Key::loadFromAsciiSafeString(Env::asString('SECRET_KEY')));
        return $this->bearerToken;
    }

    private function getAuthHeaders(): array
    {
        return array('Authorization' => 'Bearer ' . $this->getBearerToken());
    }

    private function createDraft(array $metadata): string
    {
        $headers = $this->getAuthHeaders();
        $headers['Content-Type'] = 'application/json';
        $res = $this->httpGetter->post($this->host . 'records', array(
            'headers' => $headers,
            'json' => $metadata,
        ));
        $data = json_decode($res->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
        if (empty($data['id'])) {
            throw new ImproperActionException('InvenioRDM did not return a record ID.');
        }
        return (string) $data['id'];
    }

    private function initiateFileUpload(string $recordId, string $filename): void
    {
        $headers = $this->getAuthHeaders();
        $headers['Content-Type'] = 'application/json';
        $this->httpGetter->post(
            sprintf('%srecords/%s/draft/files', $this->host, $recordId),
            array('headers' => $headers, 'json' => array(array('key' => $filename)))
        );
    }

    /**
     * Once the draft exists, every later failure deletes it, so that a retry does not end up with two drafts
     */
    private function createDraftWithFile(array $metadata, array $params, string $filename, string $absolutePath): string
    {
        $recordId = $this->createDraft($metadata);
        try {
            if (!empty($params['community'])) {
                $this->requestCommunityReview($recordId, (string) $params['community']);
            }
            $this->initiateFileUpload($recordId, $filename);
            $this->uploadFile($recordId, $filename, $absolutePath);
            $this->commitFile($recordId, $filename);
        } catch (Throwable $e) {
            $this->deleteDraft($recordId);
            throw $e;
        }
        return $recordId;
    }

    /**
     * Best effort: the original error is the one worth reporting, so a failed cleanup is only logged
     */
    private function deleteDraft(string $recordId): void
    {
        try {
            $this->httpGetter->delete(
                sprintf('%srecords/%s/draft', $this->host, $recordId),
                array('headers' => $this->getAuthHeaders()),
            );
        } catch (Throwable $e) {
            App::getDefaultLogger()->warning(sprintf('Could not delete InvenioRDM draft %s after a failed export: %s', $recordId, $e->getMessage()));
        }
    }

    private function writeEln(AbstractEntity $entity, string $absolutePath): void
    {
        $maker = new MakeEln(
            App::getDefaultLogger(),
            new ZipStream(sendHttpHeaders: false),
            $this->requester,
            array($entity),
            new Instance2Rors(),
            new Teams2Rors($this->requester->getTeam(), false),
            new Users2Rors($this->requester->getUserid(), false),
            CompoundsFactory::getCompounds($this->requester),
            // the history of the entry must not be published to an external repository
            includeChangelog: false,
        );
        $maker->writeToFile($absolutePath);
    }

    private function uploadFile(string $recordId, string $filename, string $absolutePath): void
    {
        $headers = $this->getAuthHeaders();
        $headers['Content-Type'] = 'application/octet-stream';
        $this->httpGetter->put(
            sprintf('%srecords/%s/draft/files/%s/content', $this->host, $recordId, $filename),
            array('headers' => $headers, 'body' => fopen($absolutePath, 'rb'))
        );
    }

    /**
     * parent.communities is dump-only, so a community is attached through a review request.
     * This only creates the request: nothing is submitted or published.
     */
    private function requestCommunityReview(string $recordId, string $communityId): void
    {
        $headers = $this->getAuthHeaders();
        $headers['Content-Type'] = 'application/json';
        $this->httpGetter->put(
            sprintf('%srecords/%s/draft/review', $this->host, $recordId),
            array('headers' => $headers, 'json' => array(
                'receiver' => array('community' => $communityId),
                'type' => 'community-submission',
            )),
        );
    }

    private function commitFile(string $recordId, string $filename): void
    {
        $headers = $this->getAuthHeaders();
        $this->httpGetter->post(
            sprintf('%srecords/%s/draft/files/%s/commit', $this->host, $recordId, $filename),
            array('headers' => $headers)
        );
    }

    // only the communities the user is a member of: the full list can hold thousands of entries on a large instance
    private function getCommunities(): array
    {
        return $this->getList('user/communities');
    }

    private function getResourceTypes(): array
    {
        return $this->getList('vocabularies/resourcetypes');
    }

    private function getLicenses(): array
    {
        return $this->getList('vocabularies/licenses');
    }

    // the API paginates (10 or 25 hits by default) and the select controls have no remote search, so fetch everything in one page
    private function getList(string $endpoint): array
    {
        $res = $this->httpGetter->get(sprintf('%s%s?size=%d', $this->host, $endpoint, self::LIST_SIZE), $this->getAuthHeaders());
        return json_decode($res->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Turn an error response from InvenioRDM into a message the user can act on, instead of a generic 500
     */
    private function toImproperAction(RequestException $e): ImproperActionException
    {
        $response = $e->getResponse();
        if ($response === null) {
            return new ImproperActionException(sprintf('Error communicating with InvenioRDM: %s', $e->getMessage()), null, $e);
        }
        $status = $response->getStatusCode();
        if ($status === 401 || $status === 403) {
            return new ImproperActionException(_('InvenioRDM refused the request: your API token is invalid, expired or lacks the required permissions. Please update it in your user preferences.'), null, $e);
        }
        $details = array();
        $body = json_decode((string) $response->getBody(), true);
        if (is_array($body)) {
            if (!empty($body['message'])) {
                $details[] = (string) $body['message'];
            }
            // validation errors come as a list of {field, messages}
            foreach (is_array($body['errors'] ?? null) ? $body['errors'] : array() as $error) {
                if (is_array($error) && isset($error['field'])) {
                    $details[] = sprintf('%s: %s', (string) $error['field'], implode(' ', (array) ($error['messages'] ?? array())));
                }
            }
        }
        return new ImproperActionException(
            sprintf('InvenioRDM returned an error (%d). %s', $status, implode(' ', $details)),
            null,
            $e,
        );
    }

    private function buildMetadata(array $params, AbstractEntity $entity): array
    {
        // personal creators require family_name, so use the owner's structured name rather than the display string
        $owner = new Users((int) $entity->entityData['userid']);
        $creator = array(
            'type' => 'personal',
            'given_name' => (string) $owner->userData['firstname'],
            'family_name' => (string) $owner->userData['lastname'],
        );
        if (!empty($owner->userData['orcid'])) {
            $creator['identifiers'] = array(array('scheme' => 'orcid', 'identifier' => (string) $owner->userData['orcid']));
        }
        return array(
            'metadata' => array(
                // the form marks these as required, but the API can be called directly
                'title' => Guard::getNonEmptyStringValueOfRequiredParam('title', $params),
                'publication_date' => (string) ($params['date'] ?? date('Y-m-d')),
                'resource_type' => array('id' => Guard::getNonEmptyStringValueOfRequiredParam('resource_type', $params)),
                'creators' => array(array('person_or_org' => $creator)),
                'description' => Guard::getNonEmptyStringValueOfRequiredParam('description', $params),
                'rights' => array(array('id' => Guard::getNonEmptyStringValueOfRequiredParam('license', $params))),
            ),
            // only the draft is created: the user can still restrict access in InvenioRDM before publishing
            'access' => array(
                'record' => 'public',
                'files' => 'public',
            ),
        );
    }
}
