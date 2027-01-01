<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Elabftw\App;
use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\FsTools;
use Elabftw\Elabftw\Migrations;
use Elabftw\Elabftw\SchemaVersionChecker;
use Elabftw\Enums\Action;
use Elabftw\Enums\ApiEndpoint;
use Elabftw\Enums\ApiSubModels;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\ExportFormat;
use Elabftw\Enums\Storage;
use Elabftw\Exceptions\AppException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidApiSubModelException;
use Elabftw\Factories\LinksFactory;
use Elabftw\Import\Handler as ImportHandler;
use Elabftw\Interfaces\OntologyLookupInterface;
use Elabftw\Interfaces\RestInterface;
use Elabftw\Make\ReportsHandler;
use Elabftw\Make\Exports;
use Elabftw\Make\MakeStorageHazardsPdf;
use Elabftw\Make\MakeUploadGroupZip;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\ApiKeys;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Batch;
use Elabftw\Models\BodyRevisions;
use Elabftw\Models\Branding;
use Elabftw\Models\Comments;
use Elabftw\Models\Compounds;
use Elabftw\Models\CompoundsGhsStatements;
use Elabftw\Models\Config;
use Elabftw\Models\Dspace;
use Elabftw\Models\ExperimentsCategories;
use Elabftw\Models\ExperimentsStatus;
use Elabftw\Models\ExtraFieldsKeys;
use Elabftw\Models\FavTags;
use Elabftw\Models\GhsStatements;
use Elabftw\Models\Idps;
use Elabftw\Models\IdpsCerts;
use Elabftw\Models\IdpsEndpoints;
use Elabftw\Models\IdpsSources;
use Elabftw\Models\Info;
use Elabftw\Models\Instance;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\InstanceWebhooks;
use Elabftw\Models\InvenioRdm;
use Elabftw\Models\Items;
use Elabftw\Models\ItemsStatus;
use Elabftw\Models\Links\AbstractContainersLinks;
use Elabftw\Models\Notifications\EventDeleted;
use Elabftw\Models\Notifications\UserNotifications;
use Elabftw\Models\Ontologies;
use Elabftw\Models\OntologyProviders;
use Elabftw\Models\OntologyTerms;
use Elabftw\Models\ProcurementRequests;
use Elabftw\Models\RequestActions;
use Elabftw\Models\Reactions;
use Elabftw\Models\ResourcesCategories;
use Elabftw\Models\Scheduler;
use Elabftw\Models\SigKeys;
use Elabftw\Models\StepGroups;
use Elabftw\Models\Steps;
use Elabftw\Models\StorageUnits;
use Elabftw\Models\Tags;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\TeamsWebhooks;
use Elabftw\Models\TeamTags;
use Elabftw\Models\Todolist;
use Elabftw\Models\UnfinishedSteps;
use Elabftw\Models\UploadGroups;
use Elabftw\Models\Uploads;
use Elabftw\Models\UserRequestActions;
use Elabftw\Models\Users2Rors;
use Elabftw\Models\UsersWebhooks;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Models\UserUploads;
use Elabftw\Services\Email;
use Elabftw\Services\Filter;
use Elabftw\Services\HttpGetter;
use Elabftw\Services\MpdfProvider;
use Elabftw\Services\Ols4Client;
use Elabftw\Services\OpenBabelFingerprinter;
use Elabftw\Services\UnifiedLinks;
use Exception;
use GuzzleHttp\Client;
use JsonException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use ValueError;
use Override;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use ZipStream\ZipStream;

use function array_filter;
use function array_map;
use function array_values;
use function dirname;
use function explode;
use function implode;
use function in_array;
use function json_decode;
use function rtrim;
use function sprintf;
use function str_starts_with;
use function trim;

/**
 * For API V2 requests
 */
final class Apiv2Controller extends AbstractApiController
{
    /** Submodels of an entry that anonymous users can read: the ones the entry page shows them */
    public const array ANONYMOUS_ENTITY_SUBMODELS = array(
        ApiSubModels::CompoundsLinks,
        ApiSubModels::ExperimentsLinks,
        ApiSubModels::ItemsLinks,
        ApiSubModels::Reactions,
        ApiSubModels::StepGroups,
        ApiSubModels::Steps,
        ApiSubModels::Tags,
        ApiSubModels::UploadGroups,
        ApiSubModels::Uploads,
    );

    private array $allowedMethods = array('GET', 'POST', 'DELETE', 'PATCH');

    private RestInterface $Model;

    private ?int $subId = null;

    private ?string $subIdString = null;

    private bool $hasSubmodel = false;

    private array $reqBody = array();

    private ExportFormat $format = ExportFormat::None;

    private Action $action = Action::Create;

    #[Override]
    public function getResponse(): Response
    {
        try {
            $this->parseReq();

            $this->applyRestrictions();

            return match ($this->Request->getMethod()) {
                Request::METHOD_GET => $this->handleGet(),
                Request::METHOD_POST => $this->handlePost(),
                Request::METHOD_DELETE => new JsonResponse($this->Model->destroy($this->Request->query->getBoolean('recursive')), Response::HTTP_NO_CONTENT),
                Request::METHOD_PATCH => new JsonResponse($this->handlePatch()),
                // send error 405 for Method Not Allowed, with Allow header as per spec:
                // https://tools.ietf.org/html/rfc7231#section-7.4.1
                // Note: can only be triggered with a HEAD because the allowed methods are filtered at nginx level too
                default => new Response('Invalid HTTP request method!', Response::HTTP_METHOD_NOT_ALLOWED, array('Allow' => implode(', ', $this->allowedMethods)))
            };
        } catch (AppException $e) {
            $error = array(
                'code' => $e->getCode(),
                'message' => $e->getMessage(),
                'description' => $e->getDescription(),
            );
            return new JsonResponse($error, $e->getHttpCode());
        } catch (BadRequestException $e) {
            // thrown by InputBag when a parameter doesn't have the expected type
            $error = array(
                'code' => Response::HTTP_BAD_REQUEST,
                'message' => 'Invalid parameter',
                'description' => $e->getMessage(),
            );
            return new JsonResponse($error, $error['code']);
        } catch (Exception $e) {
            $message = $e->getMessage();
            if ($e->getPrevious() !== null) {
                $message .= ' ' . $e->getPrevious()->getMessage();
            }
            $error = array(
                'code' => 500,
                'message' => 'Unexpected error',
                'description' => $message,
            );
            return new JsonResponse($error, $error['code']);
        }
    }

    /**
     * Set the id and endpoints fields
     */
    #[Override]
    protected function parseReq(): array
    {
        $req = parent::parseReq();
        // load Model
        $this->Model = $this->getModel();
        // load submodel
        $submodel = (string) ($req[5] ?? '');
        $subIdString = $req[6] ?? '';
        // no id for /instance
        if ($this->Model instanceof Instance) {
            $submodel = (string) ($req[4] ?? '');
            $subIdString = $req[5] ?? '';
        }
        if (!empty($submodel)) {
            $subId = (int) $subIdString;
            $this->subIdString = !empty($subIdString) ? $subIdString : null;
            $this->subId = $subId > 0 ? $subId : null;
            $apiSubModel = ApiSubModels::tryFrom($submodel);
            // before getSubModel(): it reads the whole entry and builds the submodel, which is wasted on a request we refuse
            $this->applyAnonymousSubModelRestrictions($apiSubModel);
            $this->Model = $this->getSubModel($apiSubModel);
            $this->hasSubmodel = true;
        }

        // FORMAT
        if ($this->Request->query->has('format')) {
            try {
                $this->format = ExportFormat::from($this->Request->query->getAlpha('format'));
            } catch (ValueError) {
                throw new ImproperActionException(
                    sprintf('Incorrect value for format parameter. Available values are: %s.', ExportFormat::toCsList())
                );
            }
            if ($this->Model instanceof UploadGroups && $this->format === ExportFormat::Zip && $this->Request->isMethod(Request::METHOD_GET)) {
                // Only an explicit 0 selects ungrouped uploads. The normalized subIdString loses '0'.
                if ($subIdString !== (string) ($this->subId ?? 0) || isset($req[7])) {
                    throw new ImproperActionException('Expected a non-negative upload group id.');
                }
            }
            // fit the request with what makecontroller expects
            if ($this->Model instanceof AbstractEntity) {
                $this->Request->query->set('type', $this->Model->entityType->value);
                $this->Request->query->set('id', $this->id);
            }
        }

        $contentType = $this->Request->headers->get('content-type') ?? '';
        if ($this->Request->getContent() && !str_starts_with($contentType, 'multipart/form-data')) {
            try {
                // SET REQBODY
                $this->reqBody = json_decode($this->Request->getContent(), true, 512, JSON_THROW_ON_ERROR);
                // SET ACTION
                $this->action = Action::tryFrom((string) ($this->reqBody['action'] ?? '')) ?? $this->action;
            } catch (JsonException $e) {
                throw new ImproperActionException(sprintf('Error decoding json payload: %s', $e->getMessage()));
            } catch (ValueError) {
                throw new ImproperActionException('Incorrect action value.');
            }
        }
        return $req;
    }

    private function handlePost(): Response
    {
        // special case for POST/uploads where we get the information from the "files" attribute
        if (($this->Model instanceof Uploads || $this->Model instanceof ImportHandler) && $this->action === Action::Create) {
            $file = $this->Request->files->get('file');
            if (!$file instanceof UploadedFile) {
                throw new ImproperActionException('Error reading file!');
            }
            $this->reqBody['real_name'] = $file->getClientOriginalName();
            $this->reqBody['file'] = $file;
            $this->reqBody['target'] = $this->Request->request->getString('target');
            $this->reqBody['filePath'] = $file->getPathname();
            $this->reqBody['comment'] = $this->Request->request->get('comment');
            $this->reqBody['group_id'] = $this->Request->request->get('group_id');
            $this->reqBody['entity_type'] = $this->Request->request->get('entity_type'); // can be null
            $this->reqBody['category'] = $this->Request->request->get('category'); // can be null
            $this->reqBody['owner'] = Filter::intFromBag($this->Request->request, 'owner');
            $this->reqBody['template'] = $this->Request->request->get('template'); // can be null
            // not sent when the permissions of the .eln are kept
            $this->reqBody['canread_base'] = $this->Request->request->get('canread_base'); // can be null
            $this->reqBody['canwrite_base'] = $this->Request->request->get('canwrite_base'); // can be null
            // only for a .eln whose permissions are replaced
            $this->reqBody['canread'] = $this->Request->request->get('canread'); // can be null
            $this->reqBody['canwrite'] = $this->Request->request->get('canwrite'); // can be null
            $this->reqBody['canbook_base'] = $this->Request->request->get('canbook_base'); // can be null
            $this->reqBody['canbook'] = $this->Request->request->get('canbook'); // can be null
            // posting a file to an existing upload replaces it: clients generated from the openapi spec don't send an action
            $defaultAction = $this->Model instanceof Uploads && $this->subId !== null ? Action::Replace : Action::Create;
            $this->action = Action::tryFrom($this->Request->request->getString('action', $defaultAction->value)) ?? Action::Create;
        }

        if (
            $this->Model instanceof Branding &&
            str_starts_with($this->Request->headers->get('content-type') ?? '', 'multipart/form-data')
        ) {
            $file = $this->Request->files->get('file');

            if ($file === null) {
                throw new ImproperActionException('Error reading file!');
            }

            $this->reqBody['file'] = $file;
            $this->action = Action::tryFrom($this->Request->request->getString('action')) ?? Action::Update;
        }
        $id = $this->Model->postAction($this->action, $this->reqBody);
        $location = $this->Model instanceof ApiKeys
            ? $this->Model->getApiPath()
            : sprintf('%s%d', $this->Model->getApiPath(), $id);
        return new Response('', Response::HTTP_CREATED, array('Location' => sprintf('%s/%s', Env::asUrl('SITE_URL'), $location)));
    }

    private function getArray(): array
    {
        // queried on the ontology providers, which can fail independently
        if ($this->Model instanceof OntologyLookupInterface) {
            return new OntologyLookupController($this->requester, $this->Request, $this->Model)->getResults();
        }
        if (($this->id !== null && !$this->hasSubmodel) || ($this->subId !== null && $this->hasSubmodel)) {
            $data = $this->Model->readOne();
            // done here and not in readOne(): it is only for API consumers, the rest of the app reads the entity too
            if ($this->Model instanceof AbstractEntity && !$this->hasSubmodel) {
                $data['links'] = UnifiedLinks::fromEntityData($data);
            }
            return $data;
        }
        if ($this->Model instanceof AbstractContainersLinks && $this->Request->query->getBoolean('has_any')) {
            $containersCount = $this->Model->countContainersForEntity();
            return array('has_containers' => $containersCount > 0, 'containers_count' => $containersCount);
        }
        $queryParams = $this->Model->getQueryParams($this->Request->query);
        // events nested under an entity must stay scoped to that entity, not every readable resource
        if ($this->Model instanceof Scheduler && $this->hasSubmodel) {
            return $this->Model->readOne($queryParams);
        }
        return $this->Model->readAll($queryParams);
    }

    private function handleGet(): Response
    {
        return match ($this->format) {
            ExportFormat::Binary => (
                function () {
                    if ($this->Model instanceof Uploads || $this->Model instanceof Exports || $this->Model instanceof Branding || $this->Model instanceof Reactions) {
                        $response = $this->Model->readBinary();
                        $response->isNotModified($this->Request);
                        return $response;
                    }
                    throw new ImproperActionException('Incorrect format (binary): only available for uploads/exports/branding/reactions endpoints.');
                }
            )(),
            // the hazards sheet of a location, for firefighters
            ExportFormat::Pdf => $this->Model instanceof StorageUnits
                ? new MakeStorageHazardsPdf(
                    new MpdfProvider($this->requester->userData['fullname'], $this->requester->userData['pdf_format']),
                    $this->Model,
                )->getResponse()
                : (new MakeController($this->requester, $this->Request))->getResponse(),
            ExportFormat::Csv,
            ExportFormat::Eln,
            ExportFormat::ElnHtml,
            ExportFormat::Json,
            ExportFormat::QrPdf,
            ExportFormat::QrPng,
            ExportFormat::QrSvg,
            ExportFormat::PdfA,
            ExportFormat::ZipA => (new MakeController($this->requester, $this->Request))->getResponse(),
            // GET {entity}/{id}/upload_groups/{groupId}?format=zip: all files of one group
            ExportFormat::Zip => $this->Model instanceof UploadGroups
                ? new MakeUploadGroupZip(new ZipStream(sendHttpHeaders: false), $this->Model)->getResponse()
                : (new MakeController($this->requester, $this->Request))->getResponse(),
            default => new JsonResponse($this->getArray()),
        };
    }

    private function handlePatch(): array
    {
        // Create is the default action but there are no create patch actions, they are POST
        if ($this->action === Action::Create) {
            // set default action for patch
            $this->action = Action::Update;
        }

        // this waits for the answer of an external service
        if ($this->Model instanceof OntologyProviders && $this->action === Action::Test) {
            $this->releaseSession();
        }

        return $this->Model->patch($this->action, $this->reqBody);
    }

    private function getModel(): RestInterface
    {
        return match ($this->endpoint) {
            ApiEndpoint::ApiKeys => new ApiKeys($this->requester, $this->id),
            ApiEndpoint::AuditLogs => new AuditLogs($this->requester),
            ApiEndpoint::Batch => new Batch($this->requester),
            ApiEndpoint::Compounds => (
                function () {
                    $Config = Config::getConfig();
                    $Fingerprinter = new OpenBabelFingerprinter();
                    return new Compounds(
                        new HttpGetter(new Client(), $Config->configArr['proxy'], !Env::asBool('DEV_MODE')),
                        $this->requester,
                        $Fingerprinter,
                        $Config->configArr['compounds_require_edit_rights'] === '1',
                        $this->id,
                    );
                }
            )(),
            ApiEndpoint::Config => Config::getConfig(),
            ApiEndpoint::Dspace => (
                function () {
                    $Config = Config::getConfig();
                    $proxy = Env::asBool('DSPACE_USE_PROXY') ? $Config->configArr['proxy'] : '';
                    $httpGetter = new HttpGetter(new Client(), $proxy, !Env::asBool('DEV_MODE'));
                    // Repository endpoint configured by the sysadmin.
                    /** @psalm-taint-escape ssrf */
                    $host = $Config->configArr['dspace_host'] ?? '';
                    $user = $Config->configArr['dspace_user'] ?? '';
                    $password = $Config->configArr['dspace_password'] ?? '';
                    return new Dspace($this->requester, $httpGetter, $host, $user, $password);
                }
            )(),
            ApiEndpoint::InvenioRdm => (
                function () {
                    $Config = Config::getConfig();
                    $httpGetter = new HttpGetter(new Client(), $Config->configArr['proxy'], !Env::asBool('DEV_MODE'));
                    // Repository endpoint configured by the sysadmin.
                    /** @psalm-taint-escape ssrf */
                    $host = $Config->configArr['inveniordm_host'] ?? '';
                    return new InvenioRdm($this->requester, $httpGetter, $host);
                }
            )(),
            ApiEndpoint::Idps => new Idps($this->requester, $this->id),
            ApiEndpoint::IdpsSources => new IdpsSources($this->requester, $this->id),
            ApiEndpoint::Import => new ImportHandler($this->requester, App::getDefaultLogger()),
            ApiEndpoint::Info => new Info($this->requester),
            ApiEndpoint::Instance => new Instance($this->requester, $this->getEmail(), (bool) Config::getConfig()->configArr['email_send_grouped']),
            ApiEndpoint::Export => new Exports(App::getDefaultLogger(), $this->requester, Storage::EXPORTS->getStorage(), $this->id),
            ApiEndpoint::Experiments,
            ApiEndpoint::Items,
            ApiEndpoint::ExperimentsTemplates,
            ApiEndpoint::ItemsTypes => EntityType::from($this->endpoint->value)->toInstance($this->requester, $this->id),
            ApiEndpoint::Event => new Scheduler(new Items($this->requester), $this->id),
            // otherwise it's the id of the item
            ApiEndpoint::Events => new Scheduler(
                new Items($this->requester, $this->id),
                null,
                $this->Request->query->getString('start', Scheduler::EVENT_START),
                $this->Request->query->getString('end', Scheduler::EVENT_END),
            ),
            ApiEndpoint::ExtraFieldsKeys => new ExtraFieldsKeys(
                $this->requester,
                trim($this->Request->query->getString('q')),
                Filter::intFromBag($this->Request->query, 'limit'),
                $this->getExtraFieldsKeysEntityType(),
            ),
            ApiEndpoint::FavTags => new FavTags($this->requester, $this->id),
            ApiEndpoint::GhsStatements => new GhsStatements(),
            ApiEndpoint::Ontologies => new Ontologies(
                $this->requester,
                $this->getPathSegment(4),
                trim($this->Request->query->getString('q')),
                Filter::intFromBag($this->Request->query, 'limit'),
                $this->getOntologyProviderId(),
            ),
            ApiEndpoint::OntologyProviders => new OntologyProviders($this->requester, $this->id),
            ApiEndpoint::OntologyTerms => new OntologyTerms(
                $this->requester,
                trim($this->Request->query->getString('q')),
                $this->getOntologyIds(),
                $this->getNullableQueryString('root'),
                $this->getNullableQueryString('iri'),
                Filter::intFromBag($this->Request->query, 'limit', Ols4Client::DEFAULT_LIMIT),
                $this->getOntologyProviderId(),
            ),
            ApiEndpoint::Reports => new ReportsHandler($this->requester),
            ApiEndpoint::StorageUnits => new StorageUnits($this->requester, Config::getConfig()->configArr['inventory_require_edit_rights'] === '1', $this->id),
            // Temporary informational endpoint, can be removed in 5.2
            ApiEndpoint::TeamTags => throw new ImproperActionException('Use api/v2/teams/current/tags endpoint instead.'),
            ApiEndpoint::Teams => new Teams($this->requester, $this->id),
            ApiEndpoint::Todolist => new Todolist($this->requester->userData['userid'], $this->id),
            ApiEndpoint::UnfinishedSteps => new UnfinishedSteps(
                $this->requester,
                $this->Request->query->get('scope') === 'team',
            ),
            ApiEndpoint::Users => $this->requester instanceof AnonymousUser
                ? new AnonymousUser($this->requester->getTeam())
                : new Users($this->id, $this->requester->getTeam(), $this->requester),
        };
    }

    /**
     * The optional type parameter of extra_fields_keys: an empty value means experiments and items
     */
    private function getExtraFieldsKeysEntityType(): ?EntityType
    {
        $type = $this->Request->query->getString('type');
        if ($type === '') {
            return null;
        }
        return EntityType::tryFrom($type) ?? throw new ImproperActionException(
            sprintf(
                'Invalid type parameter. Must be one of: %s',
                implode(', ', array_map(static fn(EntityType $case): string => $case->value, EntityType::cases())),
            ),
        );
    }

    /**
     * Ontology ids are strings, so they are not parsed as the integer id of the request
     */
    private function getPathSegment(int $index): ?string
    {
        $segment = explode('/', rtrim($this->Request->getPathInfo(), '/'))[$index] ?? '';
        return $segment === '' ? null : $segment;
    }

    private function getNullableQueryString(string $key): ?string
    {
        $value = trim($this->Request->query->getString($key));
        return $value === '' ? null : $value;
    }

    /**
     * The ontology parameter accepts a comma separated list, such as ontology=go,so
     * @return string[]
     */
    private function getOntologyIds(): array
    {
        $ontology = $this->getNullableQueryString('ontology');
        if ($ontology === null) {
            return array();
        }
        return array_values(array_filter(array_map(trim(...), explode(',', $ontology)), static fn(string $id): bool => $id !== ''));
    }

    private function getOntologyProviderId(): ?int
    {
        $provider = Filter::intFromBag($this->Request->query, 'provider');
        return $provider > 0 ? $provider : null;
    }

    private function getEmail(): Email
    {
        $Config = Config::getConfig();
        return new Email(
            new SchemaVersionChecker(
                (int) $Config->configArr['schema'],
                new Migrations(
                    FsTools::getFs(dirname(__DIR__) . '/sql'),
                    useBuildInfo: !Env::asBool('DEV_MODE'),
                ),
            ),
            new Mailer(Transport::fromDsn($Config->getDsn())),
            App::getDefaultLogger(),
            $Config->configArr['mail_from'],
            Env::asBool('DEMO_MODE'),
        );
    }

    private function getSubModel(?ApiSubModels $submodel): RestInterface
    {
        if ($this->Model instanceof AbstractEntity) {
            $this->Model->readOne();
            return match ($submodel) {
                ApiSubModels::Comments => new Comments($this->Model, $this->subId),
                ApiSubModels::Containers => LinksFactory::getContainersLinks($this->Model, $this->subId),
                ApiSubModels::ExperimentsLinks => LinksFactory::getExperimentsLinks($this->Model, $this->subId),
                ApiSubModels::Events => new Scheduler($this->Model, $this->subId),
                ApiSubModels::CompoundsLinks => LinksFactory::getCompoundsLinks($this->Model, $this->subId),
                ApiSubModels::ItemsLinks => LinksFactory::getItemsLinks($this->Model, $this->subId),
                ApiSubModels::RequestActions => new RequestActions($this->requester, $this->Model, $this->subId),
                ApiSubModels::Reactions => new Reactions($this->Model, $this->subId),
                ApiSubModels::Revisions => new BodyRevisions($this->Model, $this->subId),
                ApiSubModels::StepGroups => new StepGroups($this->Model, $this->subId),
                ApiSubModels::Steps => new Steps($this->Model, $this->subId),
                ApiSubModels::Tags => new Tags($this->Model, $this->subId),
                ApiSubModels::UploadGroups => new UploadGroups($this->Model, $this->subId),
                ApiSubModels::Uploads => new Uploads($this->Model, $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::from($this->Model->entityType->value)),
            };
        }
        if ($this->Model instanceof Compounds) {
            return match ($submodel) {
                ApiSubModels::GhsStatements => new CompoundsGhsStatements($this->Model, $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::Compounds),
            };
        }
        if ($this->Model instanceof Teams) {
            if ($this->requester instanceof AnonymousUser) {
                if ($this->requester->getTeam() !== $this->Model->id) {
                    throw new ImproperActionException('Cannot query team information if not part of that team or not Sysadmin!');
                }
            } else {
                $this->Model->readOne();
            }
            return match ($submodel) {
                // backward compatibility: Status == ExperimentsStatus
                ApiSubModels::Status, ApiSubModels::ExperimentsStatus => new ExperimentsStatus($this->Model, $this->subId),
                ApiSubModels::ExperimentsCategories => new ExperimentsCategories($this->Model, $this->subId),
                ApiSubModels::ResourcesCategories => new ResourcesCategories($this->Model, $this->subId),
                ApiSubModels::ItemsStatus => new ItemsStatus($this->Model, $this->subId),
                ApiSubModels::ProcurementRequests => new ProcurementRequests($this->Model, $this->subId),
                ApiSubModels::Rors => new Teams2Rors($this->Model->id ?? 0, $this->Model->canWrite(), $this->subIdString),
                ApiSubModels::Webhooks => new TeamsWebhooks($this->Model->id ?? 0, $this->Model->canWrite(), $this->subId),
                ApiSubModels::Tags => new TeamTags($this->requester, $this->subId),
                ApiSubModels::Teamgroups => new TeamGroups($this->requester, $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::Teams),
            };
        }
        if ($this->Model instanceof Users) {
            $this->Model->readOne();
            return match ($submodel) {
                ApiSubModels::Notifications => new UserNotifications($this->Model, $this->subId),
                ApiSubModels::RequestActions => new UserRequestActions($this->Model),
                ApiSubModels::SigKeys => new SigKeys($this->requester, $this->subId),
                ApiSubModels::Rors => new Users2Rors(
                    $this->Model->getUserid(),
                    $this->requester->isAdminOf($this->Model->getUserid()),
                    $this->subIdString,
                    // any user can get the limited profile of another user, but affiliations are not part of it
                    canread: $this->requester->isAdminOf($this->Model->getUserid()),
                ),
                ApiSubModels::Webhooks => UsersWebhooks::forRequester($this->requester, $this->Model->getUserid(), $this->subId),
                // the uploads users/X/uploads endpoint forces the use of the requester
                ApiSubModels::Uploads => new UserUploads($this->requester, $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::Users),
            };
        }
        if ($this->Model instanceof Scheduler) {
            return match ($submodel) {
                ApiSubModels::Notifications => new EventDeleted(
                    $this->requester,
                    $this->Model->readOne(),
                    $this->requester->userData['fullname'],
                    eventModel: $this->Model,
                ),
                ApiSubModels::Recurrences => $this->Model->EventsRecurrence,
                default => throw new InvalidApiSubModelException(ApiEndpoint::Event),
            };
        }
        if ($this->Model instanceof Idps) {
            return match ($submodel) {
                ApiSubModels::IdpsCerts => new IdpsCerts($this->requester, $this->id, $this->subId),
                ApiSubModels::IdpsEndpoints => new IdpsEndpoints($this->requester, $this->id, $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::Idps),
            };
        }
        if ($this->Model instanceof Instance) {
            return match ($submodel) {
                ApiSubModels::Branding => new Branding($this->requester->isSysadmin(), $this->subId),
                ApiSubModels::Rors => new Instance2Rors($this->requester->isSysadmin(), $this->subIdString),
                ApiSubModels::Webhooks => new InstanceWebhooks($this->requester->isSysadmin(), $this->subId),
                default => throw new InvalidApiSubModelException(ApiEndpoint::Instance),
            };
        }
        throw new ImproperActionException('Incorrect endpoint.');
    }

    private function applyRestrictions(): void
    {
        $this->applyAnonymousRestrictions();

        if (($this->Model instanceof Config) && $this->requester->userData['is_sysadmin'] !== 1) {
            throw new ForbiddenException('Non sysadmin user tried to use a restricted api endpoint.');
        }

        $contentType = $this->Request->headers->get('content-type') ?? '';

        // allow multipart/form-data for:
        // - POST uploads/import
        // - POST branding
        // use str_starts_with because the actual header will also contain the boundary
        if (str_starts_with($contentType, 'multipart/form-data') &&
            $this->Request->getMethod() === Request::METHOD_POST &&
            (
                $this->Model instanceof Uploads ||
                $this->Model instanceof ImportHandler ||
                $this->Model instanceof Branding
            )) {
            return;
        }

        // only accept json content-type unless it's GET or DELETE (also prevents csrf!)
        if (!in_array($this->Request->getMethod(), array(Request::METHOD_GET, Request::METHOD_DELETE), true) && $contentType !== 'application/json') {
            throw new ImproperActionException('Incorrect content-type header.');
        }
    }

    /**
     * Submodels are dispatched under endpoints that anonymous users can reach, so they need their own allowlist:
     * only the ones whose content the entry page already shows to anonymous visitors.
     */
    private function applyAnonymousSubModelRestrictions(?ApiSubModels $submodel): void
    {
        if (!($this->requester instanceof AnonymousUser)) {
            return;
        }
        // an anonymous user only gets its own limited profile, none of the user submodels
        if ($this->Model instanceof Users) {
            throw new ForbiddenException();
        }
        // let other parents through: applyAnonymousRestrictions() refuses them later, except the public branding images
        // (instance/branding/{id}?format=binary), which must stay readable by anonymous visitors
        if (!($this->Model instanceof AbstractEntity)) {
            return;
        }
        if (!in_array($submodel, self::ANONYMOUS_ENTITY_SUBMODELS, true)) {
            throw new ForbiddenException();
        }
    }

    private function applyAnonymousRestrictions(): void
    {
        if (!($this->requester instanceof AnonymousUser)) {
            return;
        }
        // Branding images are public, including for logged-in anonymous visitors.
        if ($this->Model instanceof Branding && $this->format === ExportFormat::Binary && $this->Request->isMethod(Request::METHOD_GET)) {
            return;
        }
        $allowedEndpoints = array(
            ApiEndpoint::Experiments,
            ApiEndpoint::Items,
            ApiEndpoint::ExperimentsTemplates,
            ApiEndpoint::ItemsTypes,
            ApiEndpoint::ExtraFieldsKeys,
            ApiEndpoint::Users,
        );
        if (!in_array($this->endpoint, $allowedEndpoints, true)) {
            throw new ForbiddenException();
        };
        // bookings are internal team data: the scheduler is not available to anonymous visitors
        if ($this->Model instanceof Scheduler) {
            throw new ForbiddenException();
        }
        // anon users cannot enumerate another user's endpoint
        if (
            $this->endpoint === ApiEndpoint::Users
            && $this->id !== null
            && $this->id !== $this->requester->userData['userid']
        ) {
            throw new ForbiddenException();
        }
    }
}
