<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use DateTimeImmutable;
use Elabftw\AuditEvent\SignatureCreated;
use Elabftw\Elabftw\AccessPermissions;
use Elabftw\Elabftw\CompoundPermissions;
use Elabftw\Elabftw\CreateUploadFromLocalFile;
use Elabftw\Elabftw\Db;
use Elabftw\Elabftw\EntitySqlBuilder;
use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\MetadataHelpers as Mh;
use Elabftw\Elabftw\FsTools;
use Elabftw\Elabftw\Metadata;
use Elabftw\Elabftw\OntologyMetadata;
use Elabftw\Elabftw\Permissions;
use Elabftw\Elabftw\Tools;
use Elabftw\Enums\AccessType;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\ExportFormat;
use Elabftw\Enums\Meaning;
use Elabftw\Enums\Metadata as MetadataEnum;
use Elabftw\Enums\Orderby;
use Elabftw\Enums\RequestableAction;
use Elabftw\Enums\Sort;
use Elabftw\Enums\State;
use Elabftw\Exceptions\DatabaseErrorException;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Factories\LinksFactory;
use Elabftw\Interfaces\ContentParamsInterface;
use Elabftw\Interfaces\SqlBuilderInterface;
use Elabftw\Interfaces\MakeTrustedTimestampInterface;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Make\MakeBloxberg;
use Elabftw\Make\MakeCustomTimestamp;
use Elabftw\Make\MakeDeltablotTimestamp;
use Elabftw\Make\MakeDfnTimestamp;
use Elabftw\Make\MakeDgnTimestamp;
use Elabftw\Make\MakeDigicertTimestamp;
use Elabftw\Make\MakeDtrustTimestamp;
use Elabftw\Make\MakeEvidencyTimestamp;
use Elabftw\Make\MakeEvidencyTimestampDev;
use Elabftw\Make\MakeFullJson;
use Elabftw\Make\MakeGlobalSignTimestamp;
use Elabftw\Make\MakeSciMaticProof;
use Elabftw\Make\MakeSectigoTimestamp;
use Elabftw\Make\MakeUniversignTimestamp;
use Elabftw\Make\MakeUniversignTimestampDev;
use Elabftw\Models\Links\AbstractExperimentsLinks;
use Elabftw\Models\Links\AbstractItemsLinks;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Models\Users\Users;
use Elabftw\Params\ContentParams;
use Elabftw\Params\DisplayParams;
use Elabftw\Params\EntityParams;
use Elabftw\Params\ExtraFieldsOrderingParams;
use Elabftw\Params\Guard;
use Elabftw\Services\AccessKeyHelper;
use Elabftw\Services\AdvancedSearchQuery;
use Elabftw\Services\AdvancedSearchQuery\Visitors\VisitorParameters;
use Elabftw\Services\Filter;
use Elabftw\Services\HttpGetter;
use Elabftw\Services\SignatureHelper;
use Elabftw\Services\TeamsHelper;
use Elabftw\Traits\EntityTrait;
use GuzzleHttp\Client;
use PDO;
use PDOStatement;
use Override;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use ZipArchive;

use function array_column;
use function array_is_list;
use function array_merge;
use function implode;
use function in_array;
use function is_bool;
use function json_encode;
use function ksort;
use function mb_substr;
use function sprintf;
use function str_contains;
use function _;
use function array_key_exists;
use function explode;
use function intval;
use function is_array;
use function is_string;
use function json_decode;
use function str_ends_with;
use function str_replace;
use function ucfirst;
use function array_fill;
use function array_map;
use function count;
use function ctype_digit;
use function array_replace;
use function trim;
use function array_filter;
use function preg_replace;
use function preg_match;
use function strlen;
use function preg_replace_callback;
use function rawurlencode;
use function is_scalar;
use function array_values;
use function addcslashes;
use function array_keys;
use function preg_split;

use const JSON_HEX_APOS;
use const JSON_THROW_ON_ERROR;

/**
 * The mother class of Experiments, Items, Templates and ItemsTypes
 */
abstract class AbstractEntity extends AbstractRest
{
    use EntityTrait;

    public const string EMPTY_CAN_JSON = '{"teams": [], "teamgroups": [], "users": []}';

    protected const string FORCE_TEMPLATE_KEY = '';

    public AbstractExperimentsLinks $ExperimentsLinks;

    public AbstractItemsLinks $ItemsLinks;

    public Uploads $Uploads;

    public ExclusiveEditMode $ExclusiveEditMode;

    public EntityType $entityType;

    public bool $alwaysShowOwned = false;

    public bool $isReadOnly = false;

    // inserted in sql
    public array $extendedValues = array();

    // inserted in sql
    private string $extendedFilter = '';

    private bool $readAfterPatch = true;

    // set by readOneFull(): readOne() then gives the reactions with their drawings instead of their summaries
    private bool $withFullReactions = false;

    /**
     * @param bool $withChangelog false to skip reading the changelog in readOne(): it grows with every save, and the entry pages
     * do not display it (the changelog mode reads it on its own)
     */
    public function __construct(
        public Users $Users,
        public ?int $id = null,
        public ?bool $bypassReadPermission = false,
        public ?bool $bypassWritePermission = false,
        public bool $withChangelog = true,
    ) {
        parent::__construct();

        $this->ExperimentsLinks = LinksFactory::getExperimentsLinks($this);
        $this->ItemsLinks = LinksFactory::getItemsLinks($this);
        $this->Uploads = new Uploads($this);
        $this->ExclusiveEditMode = new ExclusiveEditMode($this);
        // readOne() also sets isReadOnly if another user has the entry in exclusive edit mode
        $this->setId($id);
    }

    abstract public function create(
        ?string $title = null,
        ?string $body = null,
        ?DateTimeImmutable $date = null,
        BasePermissions $canreadBase = BasePermissions::User,
        BasePermissions $canwriteBase = BasePermissions::User,
        string $canread = self::EMPTY_CAN_JSON,
        string $canwrite = self::EMPTY_CAN_JSON,
        bool $canreadIsImmutable = false,
        bool $canwriteIsImmutable = false,
        array $tags = array(),
        ?int $category = null,
        ?int $status = null,
        ?int $customId = null,
        ?string $metadata = null,
        BinaryValue $hideMainText = BinaryValue::False,
        int $rating = 0,
        BodyContentType $contentType = BodyContentType::Html,
        ?EntityType $createdFromType = null,
        ?int $createdFromId = null,
    ): int;

    // Duplicate an entity, adding ' I' to the title to make the copy noticeable.
    abstract public function duplicate(bool $copyFiles = false, bool $linkToOriginal = false): int;

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        if (in_array($action, array(Action::Create, Action::Duplicate), true)) {
            $this->guardTemplateCreation();
        }
        return match ($action) {
            Action::Create => (
                function () use ($reqBody) {
                    $metadata = null;
                    if (!empty($reqBody['metadata'])) {
                        $metadata = is_string($reqBody['metadata'])
                            ? $reqBody['metadata']
                            : json_encode($reqBody['metadata'], JSON_THROW_ON_ERROR);
                    }


                    // create an entity from a template
                    if (isset($reqBody['template']) && ((int) $reqBody['template']) !== -1) {
                        $template = $this->entityType->toTemplateEntity($this->Users, (int) $reqBody['template']);

                        $title = $reqBody['title'] ?? null;
                        $overrideCreateParams = array();

                        if ($metadata) {
                            $overrideCreateParams['metadata'] = Mh::mergeMetadata(
                                $template->entityData['metadata'],
                                $metadata,
                            );
                        }
                        return $this->copyEntityFrom(sourceEntity: $template, title: $title, blankExtrafields: false, overrideCreateParams: $overrideCreateParams);
                    }
                    // create a template from current entity
                    if (isset($reqBody['entity']) && ((int) $reqBody['entity']) !== -1) {
                        if (!($this instanceof AbstractTemplateEntity)) {
                            throw new ImproperActionException('The entity parameter is only valid for template creation.');
                        }
                        $entity = $this->entityType->toConcreteEntity($this->Users, (int) $reqBody['entity']);
                        $title = $reqBody['title'] ?? null;
                        return $this->copyEntityFrom(sourceEntity: $entity, title: $title);
                    }
                    // check if use of template is enforced at team level for this entity
                    $teamConfigArr = new Teams($this->Users, $this->Users->team)->selectOne();
                    $this->enforceTemplate($teamConfigArr);
                    if (!isset($reqBody['category']) || $reqBody['category'] === -1) {
                        $reqBody['category'] = null;
                    }
                    // convert to int only if not empty, otherwise send null: we don't want to convert a null to int, as it would send 0
                    $category = !empty($reqBody['category']) ? (int) $reqBody['category'] : null;
                    $status = !empty($reqBody['status']) ? (int) $reqBody['status'] : null;

                    // force tags to be an array
                    $tags = $reqBody['tags'] ?? null;
                    if (is_string($tags)) {
                        $tags = array($tags);
                    }
                    // for backward compatibility, see if there is a base param in the json and use that, and fallback on default if not
                    $canreadBase = $this->getCanBaseFromJson($reqBody['canread'] ?? null, BasePermissions::from($this->Users->userData['default_read_base']));
                    $canwriteBase = $this->getCanBaseFromJson($reqBody['canwrite'] ?? null, BasePermissions::from($this->Users->userData['default_write_base']));
                    // now override this with the modern canread_base param if it's sent
                    if (array_key_exists('canread_base', $reqBody)) {
                        $canreadBase = BasePermissions::tryFrom((int) ($reqBody['canread_base'])) ?? throw new ImproperActionException('Invalid canread_base parameter');
                    }
                    if (array_key_exists('canwrite_base', $reqBody)) {
                        $canwriteBase = BasePermissions::tryFrom((int) ($reqBody['canwrite_base'])) ?? throw new ImproperActionException('Invalid canwrite_base parameter');
                    }
                    $useMarkdown = $this->Users->userData['use_markdown'] === 1;
                    $contentType = isset($reqBody['content_type'])
                        ? BodyContentType::from($reqBody['content_type'])
                        : ($useMarkdown ? BodyContentType::Markdown : BodyContentType::Html);
                    return $this->create(
                        title: $reqBody['title'] ?? null,
                        body: $reqBody['body'] ?? null,
                        canreadBase: $canreadBase,
                        canwriteBase: $canwriteBase,
                        canread: $reqBody['canread'] ?? $this->Users->userData['default_read'],
                        canwrite: $reqBody['canwrite'] ?? $this->Users->userData['default_write'],
                        canreadIsImmutable: (bool) ($reqBody['canread_is_immutable'] ?? false),
                        canwriteIsImmutable: (bool) ($reqBody['canwrite_is_immutable'] ?? false),
                        tags: $tags ?? array(),
                        category: $category,
                        status: $status,
                        metadata: $metadata,
                        contentType: $contentType,
                    );
                }
            )(),
            Action::Duplicate => $this->duplicate((bool) ($reqBody['copyFiles'] ?? false), (bool) ($reqBody['linkToOriginal'] ?? false)),
            default => throw new ImproperActionException('Invalid action parameter.'),
        };
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('api/v2/%s/', $this->entityType->value);
    }

    /**
     * Signal that a submodel has been modified (such as steps or links).
     * The modified_at column is automatically updated when the entity row is modified, but not if a child model is modified,
     * so this need to be called after a post/patch/delete action on the submodel.
     */
    public function touch(): bool
    {
        $sql = sprintf('UPDATE %s SET modified_at = NOW(), lastchangeby = :userid WHERE id = :id', $this->entityType->value);
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':userid', $this->Users->requester->userid, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    public function lock(): array
    {
        $this->checkToggleLockPermissions();
        return $this->toggleLock(1);
    }

    public function unlock(): array
    {
        $this->checkToggleLockPermissions();
        return $this->toggleLock(0);
    }

    public function toggleLock(?int $targetLockState = null): array
    {
        $this->checkToggleLockPermissions();
        $currentLockState = $this->entityData['locked'];
        if ($targetLockState !== null) {
            $currentLockState = $targetLockState === 1 ? 0 : 1;
        } else {
            $targetLockState = $currentLockState === 1 ? 0 : 1;
        }

        // if we try to unlock something we didn't lock
        if ($currentLockState === 1) {
            $this->checkUnlockPermissions();
        }

        $targetLockedBy = $targetLockState === 1 ? $this->Users->userData['userid'] : null;
        $sql = 'UPDATE ' . $this->entityType->value . ' SET locked = :locked, lockedby = :lockedby, locked_at = CURRENT_TIMESTAMP WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':locked', $targetLockState, PDO::PARAM_INT);
        $req->bindParam(':lockedby', $targetLockedBy, PDO::PARAM_INT);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        // record this action in the changelog
        $Changelog = new Changelog($this);
        $Changelog->create(new ContentParams('locked', $currentLockState === 1 ? 'Unlocked' : 'Locked'));

        // clear any request action - skip for templates
        if ($this instanceof AbstractConcreteEntity) {
            $RequestActions = new RequestActions($this->Users, $this);
            $RequestActions->remove(RequestableAction::Lock);
        }

        return $this->readOne();
    }

    /**
     * Read several entities for show mode
     * The goal here is to decrease the number of read columns to reduce memory footprint
     * The other read function is for view/edit modes where it's okay to fetch more as there is only one ID
     * Only logged in users use this function
     * @param QueryParamsInterface $displayParams display parameters like sort/limit/order by
     * @param bool $extended use it to get a full reply. used by API to get everything back
     * @psalm-suppress UnusedForeachValue
     *
     *                   \||/
     *                   |  @___oo
     *         /\  /\   / (__,,,,|
     *        ) /^\) ^\/ _)
     *        )   /^\/   _)
     *        )   _ /  / _)
     *    /\  )/\/ ||  | )_)
     *   <  >      |(,,) )__)
     *    ||      /    \)___)\
     *    | \____(      )___) )___
     *     \______(_______;;; __;;;
     *
     *          Here be dragons!
     */
    public function readShow(QueryParamsInterface $displayParams, bool $extended = false, string $can = 'canread'): array
    {
        // Allow owned entries to pass the permission filter regardless of their team
        $this->alwaysShowOwned = ($this->Users->userData['always_show_owned'] ?? 0) === 1;
        if ($displayParams->isFast()) {
            return $this->hydrateExtraFields($this->readAllSimple($displayParams), $displayParams);
        }
        // (extended) search (block must be before the call to getReadSqlBeforeWhere so extendedValues is filled)
        $plainQuery = trim($displayParams->getQuery()->getString('q'));
        $extendedQuery = trim($displayParams->getQuery()->getString('extended'));
        $searchJoinSql = '';
        $orderSql = $displayParams->getSql();

        if ($plainQuery !== '' && $extendedQuery === '' && !$this->isAdvancedSearchQuery($plainQuery)) {
            $orderSql = $this->getRelevanceOrderSql($displayParams);
            $searchJoinSql = $this->getSimpleQueryJoin($plainQuery);
            $this->addSimpleQueryBindValues($plainQuery);
            $extended = false;
        } elseif ($displayParams->hasUserQuery()) {
            $this->processExtendedQuery($displayParams->getUserQuery());
            $extended = true;
        }
        if ($displayParams->isFull()) {
            $extended = true;
        }

        $displayFilterSql = $displayParams->getFilterSql();
        $withCompounds = $this->needsCompoundsJoin($displayFilterSql);
        $withUploads = $this->needsUploadsJoin();

        $EntitySqlBuilder = $this->getSqlBuilder();
        if ($searchJoinSql !== '' && $EntitySqlBuilder instanceof EntitySqlBuilder) {
            $EntitySqlBuilder->setSearchJoinSql($searchJoinSql);
        }
        if (
            $EntitySqlBuilder instanceof EntitySqlBuilder
            && $this->canUseDefaultReadFastPath($displayParams, $extended, $searchJoinSql, $withCompounds, $withUploads)
        ) {
            return $this->hydrateExtraFields(
                $this->readShowDefaultPage($displayParams, $EntitySqlBuilder, $displayFilterSql, $can),
                $displayParams,
            );
        }
        $sql = $EntitySqlBuilder->getReadSqlBeforeWhere(
            $extended,
            $displayParams->getRelatedOrigin(),
            $withCompounds,
            withWriteAccess: true,
            withUploads: $withUploads,
        );

        $sql .= ' WHERE 1=1 ';

        // add externally added filters
        $sql .= $this->filterSql;

        // add filters like related, owner or category
        $sql .= $displayFilterSql;

        // dirty hack so we don't take the state query param into account if state is present in extended query
        $stateSql = $displayParams->getStatesSql('entity');
        $stateInExtended = str_contains($this->extendedFilter, 'entity.state');
        if ($stateInExtended) {
            $stateSql = '';
        }

        // add the json permissions
        $sql .= $EntitySqlBuilder->getCanFilter($can, $stateInExtended || $this->statesIncludeDeleted($displayParams));
        $sqlArr = array(
            $this->extendedFilter,
            $stateSql,
            'GROUP BY entity.id',
            $orderSql,
        );

        $sql .= implode(' ', $sqlArr);

        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->Users->userData['userid'], PDO::PARAM_INT);
        $displayParams->bindFilterValues($req);

        $this->bindExtendedValues($req);
        $this->Db->execute($req);

        $entities = $req->fetchAll();

        return $this->hydrateExtraFields($this->hydrateTags($entities), $displayParams);
    }

    /**
     * Read the small entity projection used by the dashboard's latest lists.
     *
     * Keep permission, scope and state filtering aligned with readShow(), but
     * limit the entity rows before joining categories. The dashboard does not
     * use pinned ordering, tags, statuses, owners, steps or comments.
     */
    public function readLatestForDashboard(QueryParamsInterface $displayParams): array
    {
        $this->alwaysShowOwned = ($this->Users->userData['always_show_owned'] ?? 0) === 1;
        $displayParams->setSkipOrderPinned(true);
        $EntitySqlBuilder = $this->getSqlBuilder();

        $sql = sprintf(
            'SELECT recent.id,
                recent.title,
                recent.modified_at,
                categoryt.title AS category_title,
                categoryt.color AS category_color,
                categoryt.color_fg AS category_color_fg
            FROM (
                SELECT entity.id,
                    entity.title,
                    entity.modified_at,
                    entity.category
                FROM %1$s AS entity
                LEFT JOIN users2teams
                    ON (users2teams.users_id = entity.userid
                        AND users2teams.teams_id = %3$d)
                WHERE 1=1
                    %4$s
                    %5$s
                    %6$s
                    %7$s
            ) AS recent
            LEFT JOIN %2$s AS categoryt
                ON (categoryt.id = recent.category)
            ORDER BY recent.modified_at DESC, recent.id DESC',
            $this->entityType->value,
            $this->entityType->toCategoryTable(),
            $this->Users->getTeam(),
            $displayParams->getFilterSql(),
            $EntitySqlBuilder->getCanFilter(AccessType::Read->value, $this->statesIncludeDeleted($displayParams)),
            $displayParams->getStatesSql('entity'),
            $displayParams->getSql(),
        );

        $req = $this->Db->prepare($sql);
        $userid = $this->Users->getUserid();
        $req->bindParam(':userid', $userid, PDO::PARAM_INT);
        $displayParams->bindFilterValues($req);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    /**
     * Read the tags of the entity
     * $items the results of all items from readShow()
     */
    public function getTags(array $items): array
    {
        $sql = sprintf(
            'SELECT DISTINCT tags2entity.tag_id, tags2entity.item_id, tags.tag, (tags_id IS NOT NULL) AS is_favorite
                FROM tags2entity
                LEFT JOIN tags
                    ON (tags2entity.tag_id = tags.id)
                LEFT JOIN favtags2users
                    ON (favtags2users.users_id = :userid
                        AND favtags2users.tags_id = tags.id)
                WHERE tags2entity.item_type = :type
                    AND tags2entity.item_id IN (%s)
                ORDER by tag',
            implode(',', array_map('intval', array_column($items, 'id')))
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':type', $this->entityType->value);
        $req->bindParam(':userid', $this->Users->userData['userid'], PDO::PARAM_INT);
        $this->Db->execute($req);
        $allTags = array();
        foreach ($req->fetchAll() as $tags) {
            $allTags[$tags['item_id']][] = $tags;
        }
        return $allTags;
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        // a Review action doesn't do anything: TODO leave a comment
        if ($action === Action::Review) {
            $RequestActions = new RequestActions($this->Users, $this);
            $RequestActions->remove(RequestableAction::Review);
            return $this->readOne();
        }
        // for deleted or archived entities, allow specific actions (Restore & Unarchive)
        $state = $this->entityData['state'] ?? null;
        // Allow RemoveExclusiveEditMode even on deleted entities: when navigating away from the edit page, a keepalive PATCH may be sent
        // after the entity has been deleted. This avoids a race condition where the client tries to remove exclusive edit mode on an already-deleted entity.
        $allowedActionsOnDeleted = array(Action::Restore, Action::RemoveExclusiveEditMode);
        if ($state === State::Deleted->value && !in_array($action, $allowedActionsOnDeleted, true)) {
            throw new UnprocessableContentException(_('Only the Restore action is allowed on a deleted entity.'));
        }
        if ($state === State::Archived->value && ($action !== Action::Unarchive && $action !== Action::Archive)) {
            throw new UnprocessableContentException(_('This action is not allowed on an archived entity.'));
        }

        $requiredAccess = AccessType::Write;
        // some actions only require read access even if they are using PATCH verb
        $readAccessActions = array(Action::Pin, Action::Sign, Action::Timestamp, Action::Bloxberg);
        if (in_array($action, $readAccessActions, true)) {
            $requiredAccess = AccessType::Read;
            // allow uploading a file to that entity too
            $this->Uploads->Entity->bypassWritePermission = true;
        }
        $this->canOrExplode($requiredAccess);
        // if there is an active exclusive edit mode, entity cannot be modified
        // only user who locked can do everything
        // (sys)admin can remove locks
        // everyone can Pin, AccessKey, Bloxberg, Sign, Timestamp
        $this->ExclusiveEditMode->canPatchOrExplode($action);
        match ($action) {
            Action::AccessKey => (new AccessKeyHelper($this->entityType, $this->id))->toggleAccessKey(),
            Action::Archive => (
                function () {
                    $this->update(new EntityParams('state', State::Archived->value));
                    $this->idempotentLock();
                    // clear any request action
                    $RequestActions = new RequestActions($this->Users, $this);
                    $RequestActions->remove(RequestableAction::Archive);
                }
            )(),
            Action::Bloxberg => $this->bloxberg(),
            Action::Destroy => $this->destroy(),
            Action::Lock => $this->toggleLock(),
            Action::ForceLock => $this->lock(),
            Action::ForceUnlock => $this->unlock(),
            Action::Pin => new Pins($this)->togglePin(),
            Action::Restore => $this->restore(),
            Action::RemoveExclusiveEditMode => $this->ExclusiveEditMode->destroy(),
            Action::SetCanRead  => $this->handleCanUpdate($params, AccessType::Read),
            Action::SetCanWrite => $this->handleCanUpdate($params, AccessType::Write),
            Action::SetNextCustomId => $this->update(new EntityParams('custom_id', $this->getNextIdempotentCustomId())),
            Action::Sign => $this->sign($params['passphrase'], Meaning::from((int) $params['meaning'])),
            Action::Timestamp => $this->timestamp(),
            Action::Unarchive => $this->update(new EntityParams('state', State::Normal->value)),
            Action::UpdateMetadataField => (
                function () use ($params) {
                    foreach ($params as $key => $value) {
                        // skip action key
                        if ($key !== 'action') {
                            $this->updateJsonField((string) $key, $value);
                        }
                    }
                }
            )(),
            Action::UpdateOwner => $this->updateOwnership(
                Guard::getNonZeroPositiveIntValueOfRequiredParam('userid', $params),
                Guard::getNonZeroPositiveIntValueOfRequiredParam('team', $params),
            ),
            Action::Update => (
                function () use ($params) {
                    if (array_key_exists('userid', $params) || array_key_exists('team', $params)) {
                        throw new ImproperActionException("Use the 'action:updateowner' to transfer ownership.");
                    }
                    $currentContentType = BodyContentType::from((int) $this->entityData['content_type']);
                    $contentType = BodyContentType::tryFrom((int) ($params['content_type'] ?? $this->entityData['content_type']))
                        ?? throw new ImproperActionException('Invalid content type.');
                    // Body filtering must use the final content type, regardless of parameter order.
                    $this->entityData['content_type'] = $contentType->value;

                    // Persist the safe content type before storing raw Markdown.
                    if (
                        $currentContentType === BodyContentType::Html
                        && $contentType === BodyContentType::Markdown
                    ) {
                        $this->update(new EntityParams('content_type', (string) $contentType->value));
                        unset($params['content_type']);
                    }

                    // Sanitize the complete resulting body before exposing it as HTML.
                    if (
                        $currentContentType === BodyContentType::Markdown
                        && $contentType === BodyContentType::Html
                    ) {
                        $hasBodyUpdate = false;
                        foreach ($params as $key => $value) {
                            if ($key === 'body' || $key === 'bodyappend') {
                                $this->update(new EntityParams($key, (string) $value));
                                unset($params[$key]);
                                $hasBodyUpdate = true;
                            }
                        }
                        if (!$hasBodyUpdate) {
                            $this->update(new EntityParams('body', $this->readColumn('body')));
                        }
                    }
                    foreach ($params as $key => $value) {
                        $this->update(new EntityParams($key, (string) $value));
                    }
                }
            )(),
            default => throw new ImproperActionException('Invalid action parameter.'),
        };
        if ($this->readAfterPatch) {
            return $this->readOne();
        }
        return array();
    }

    #[Override]
    public function getQueryParams(?InputBag $query = null): DisplayParams
    {
        return new DisplayParams(
            requester: $this->Users,
            entityType: $this->entityType,
            query: $query,
        );
    }

    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        return $this->readShow($queryParams ?? $this->getQueryParams());
    }

    #[Override]
    public function readOne(): array
    {
        if ($this->id === null) {
            throw new ImproperActionException('No id was set!');
        }
        $request = Request::createFromGlobals();
        $queryParams = $this->getQueryParams($request->query);
        $sql = $this->getSqlBuilder()->getReadSqlBeforeWhere(true);

        $sql .= sprintf(' WHERE entity.id = %d', $this->id);

        $req = $this->Db->prepare($sql);
        if (str_contains($sql, ':userid')) {
            $req->bindParam(':userid', $this->Users->userid, PDO::PARAM_INT);
        }
        $this->Db->execute($req);
        $this->entityData = $this->Db->fetch($req);
        // Note: this is returning something with all values set to null instead of resource not found exception if the id is incorrect.
        if ($this->entityData['id'] === null) {
            throw new ResourceNotFoundException();
        }
        $this->canOrExplode(AccessType::Read);
        $this->entityData['steps'] = new Steps($this)->readAll();
        $this->entityData['step_groups'] = new StepGroups($this)->readAll();
        // summaries only, unless for readOneFull(): this runs on every read of the entry, including the response to each autosave
        $Reactions = new Reactions($this);
        $this->entityData['reactions'] = $this->withFullReactions ? $Reactions->readFull() : $Reactions->readSummaries();
        $this->entityData['experiments_links'] = $this->ExperimentsLinks->readAll();
        $this->entityData['items_links'] = $this->ItemsLinks->readAll();
        $this->entityData['related_experiments_links'] = $this->ExperimentsLinks->readRelated();
        $this->entityData['related_items_links'] = $this->ItemsLinks->readRelated();
        $this->entityData['upload_groups'] = new UploadGroups($this)->readAll();
        // the state from the request only toggles archived uploads: deleted ones must never be listed here,
        // or the zip and pdf exports built from entityData would serve their content
        $queryParams->states = array_values(array_filter(
            $queryParams->getStates(),
            fn(State $state): bool => $state !== State::Deleted,
        )) ?: array(State::Normal);
        $this->entityData['uploads'] = $this->Uploads->readAll($queryParams);
        $this->entityData['changelog'] = $this->withChangelog ? new Changelog($this)->readAll() : array();
        $this->entityData['comments'] = new Comments($this)->readAll();
        $this->entityData['page'] = mb_substr($this->entityType->toPage(), 0, -4);
        $CompoundsLinks = LinksFactory::getCompoundsLinks($this);
        $this->entityData['compounds_links'] = $CompoundsLinks->readAll();
        $ContainersLinks = LinksFactory::getContainersLinks($this);
        $this->entityData['containers'] = $ContainersLinks->readAll();
        $this->entityData['sharelink'] = sprintf(
            '%s/%s?mode=view&id=%d%s',
            Env::asUrl('SITE_URL'),
            $this->entityType->toPage(),
            $this->id,
            // add a share link
            !empty($this->entityData['access_key'])
                ? sprintf('&access_key=%s', $this->entityData['access_key'])
                : '',
        );
        // add the body as html
        $this->entityData['body_html'] = $this->entityData['body'];
        // convert from markdown only if necessary
        if ($this->entityData['content_type'] === BodyContentType::Markdown->value) {
            $this->entityData['body_html'] = Tools::md2html($this->entityData['body'] ?? '');
        }
        $accessKey = $request->query->getString('access_key');
        // the access_key column is hidden from readers without write access (see EntitySqlBuilder), so check the key against the database
        if (
            $accessKey !== ''
            && new AccessKeyHelper($this->entityType, $this->id)->isValidFor($accessKey)
        ) {
            $this->entityData['body_html'] = $this->appendAccessKeyToDownloadUrls($this->entityData['body_html'] ?? '', $accessKey);
        }
        if (!empty($this->entityData['metadata'])) {
            $this->entityData['metadata_decoded'] = json_decode($this->entityData['metadata']);
        }
        $exclusiveEditMode = $this->ExclusiveEditMode->readOne();
        $this->entityData['exclusive_edit_mode'] = empty($exclusiveEditMode) ? null : $exclusiveEditMode;
        // reuse the row we just read instead of querying it again with isActive()
        if ($this->ExclusiveEditMode->isActiveFromData($exclusiveEditMode)) {
            $this->isReadOnly = true;
        }
        $this->entityData['created_from_type_human'] = EntityType::fromInt($this->entityData['created_from_type'])?->toGenre();
        $this->entityData['canread_base_human'] = BasePermissions::from($this->entityData['canread_base'])->toHuman();
        $this->entityData['canwrite_base_human'] = BasePermissions::from($this->entityData['canwrite_base'])->toHuman();
        if (isset($this->entityData['canbook_base'])) {
            $this->entityData['canbook_base_human'] = BasePermissions::from($this->entityData['canbook_base'])->toHuman();
        }
        if (!$this->Users instanceof AnonymousUser) {
            $this->entityData['surrounding_bookers'] = $this->getSurroundingBookers();
        }

        $this->entityData = $this->hydrateTag($this->entityData);

        ksort($this->entityData);
        return $this->entityData;
    }

    public function readOneFull(): array
    {
        // a full export carries what is needed to draw and edit the reactions again
        $this->withFullReactions = true;
        try {
            $base = $this->readOne();
        } finally {
            $this->withFullReactions = false;
        }
        // anonymous users cannot access revisions, including reaction revisions
        $isAnonymous = $this->Users instanceof AnonymousUser;
        $base['revisions'] = $isAnonymous
            ? array()
            : new BodyRevisions($this)->readAll();
        $base['reaction_history'] = $isAnonymous
            ? array()
            : new Reactions($this)->readAllHistory();
        // we want to include ALL uploaded files
        $base['uploads'] = (new Uploads($this))->readAll(
            $this->getQueryParams(new InputBag(array('state' => '1,2,3')))
        );
        ksort($base);
        return $base;
    }

    public function readAllSimple(QueryParamsInterface $displayParams): array
    {
        $canFilter = $this->getSqlBuilder()->getCanFilter(AccessType::Read->value, $this->statesIncludeDeleted($displayParams));
        $displayParams->setSkipOrderPinned(true);
        $intQuery = intval($displayParams->getFastq());
        // if the query has a numeric part, we also try and match the custom_id or id exactly
        $idSql = '';
        if ($intQuery > 0) {
            $idSql = 'OR entity.id = :intQuery OR entity.custom_id = :intQuery';
        }

        $sql = 'SELECT entity.id, entity.title, entity.custom_id, entity.state, entity.category,
            categoryt.color AS category_color,
            categoryt.title AS category_title,
            statust.color AS status_color,
            statust.title AS status_title,
            CONCAT(users.firstname, " ", users.lastname) AS fullname,
            "' . $this->entityType->value . '" AS type,
            "' . $this->entityType->toPage() . '" AS page
            FROM ' . $this->entityType->value . ' AS entity
            LEFT JOIN ' . $this->entityType->toCategoryTable() . ' AS categoryt ON entity.category = categoryt.id
            LEFT JOIN ' . $this->entityType->toStatusTable() . ' AS statust ON entity.status = statust.id
            LEFT JOIN users ON entity.userid = users.userid
            LEFT JOIN
                users2teams ON (users2teams.users_id = entity.userid AND users2teams.teams_id = :teamid)
            WHERE 1=1
            ' . $canFilter . '
                AND (entity.title LIKE :query ' . $idSql . ')
            ' . $displayParams->getFilterSql() . '
            ' . $displayParams->getStatesSql('entity') . '
            ' . $displayParams->getSql();
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->Users->userid, PDO::PARAM_INT);
        $req->bindParam(':teamid', $this->Users->team, PDO::PARAM_INT);
        $req->bindValue(':query', '%' . $displayParams->getFastq() . '%');
        $displayParams->bindFilterValues($req);
        if ($intQuery > 0) {
            $req->bindValue(':intQuery', $intQuery, PDO::PARAM_INT);
        }
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    /**
     * Whether the requester may transfer ownership of this entry, before looking at the destination
     * Also used by the view to decide if the transfer button is enabled, so both stay in sync.
     * Admin rights in another team must not grant anything here: only the entry team matters.
     */
    public function canTransferOwnership(): bool
    {
        // anonymous readers of public entries have no userid to compare with
        if ($this->Users instanceof AnonymousUser) {
            return false;
        }
        $entryTeam = (int) $this->entityData['team'];
        // the owner must be logged in the entry team to act on it
        $isOwnerInEntryTeam = (int) $this->entityData['userid'] === $this->Users->getUserid()
            && $entryTeam === $this->Users->getTeam();
        return $isOwnerInEntryTeam
            || $this->Users->isSysadmin()
            || $this->Users->isAdminOfTeam($entryTeam);
    }

    // Check if we have the permission to read/write or throw an exception
    public function canOrExplode(AccessType $rw): void
    {
        if ($this->id === null) {
            throw new ImproperActionException('Cannot check permissions without an id!');
        }
        if ($this->bypassWritePermission && $rw === AccessType::Write) {
            return;
        }
        if ($this->bypassReadPermission && $rw === AccessType::Read) {
            return;
        }
        $permissions = $this->getPermissions();

        // READ ONLY?
        if (
            ($permissions->read && !$permissions->write)
            || (array_key_exists('locked', $this->entityData) && $this->entityData['locked'] === 1
            || $this->entityData['state'] === State::Deleted->value)
        ) {
            $this->isReadOnly = true;
        }

        if (!$permissions->fromCan($rw)) {
            throw new ForbiddenException();
        }
        // the trash is only visible to those who can restore from it: an entry that was public when deleted must not stay readable
        // not found rather than forbidden: for these readers the entry is gone, and they should not learn it still exists
        // keep in sync with EntitySqlBuilder::canSeeDeleted()
        if ($this->entityData['state'] === State::Deleted->value && !$this->canSeeDeleted($permissions)) {
            throw new ResourceNotFoundException();
        }
    }

    // generate a title useful for zip folder name for instance: shortened, with category and short elabid
    public function toFsTitle(): string
    {
        $prefix = '';
        if ($this->entityData['category_title']) {
            $prefix = Filter::forFilesystemTitle($this->entityData['category_title']) . ' - ';
        }

        return sprintf(
            '%s%s - %s',
            $prefix,
            Filter::forFilesystemTitle($this->entityData['title']),
            Tools::getShortElabid($this->entityData['elabid'] ?? ''),
        );
    }

    /**
     * Get an array of id changed since the lastchange date supplied
     *
     * @param int $userid limit to this user
     * @param string $period 20201206-20210101
     */
    public function getIdFromLastchange(int $userid, string $period): array
    {
        if ($period === '') {
            $period = '15000101-30000101';
        }
        [$from, $to] = explode('-', $period);
        $sql = 'SELECT id FROM ' . $this->entityType->value . ' WHERE userid = :userid AND modified_at BETWEEN :from AND :to';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $userid, PDO::PARAM_INT);
        $req->bindParam(':from', $from);
        $req->bindParam(':to', $to);
        $this->Db->execute($req);

        return array_column($req->fetchAll(), 'id');
    }

    public function getIdFromCategory(int $category): array
    {
        $sql = 'SELECT id FROM ' . $this->entityType->value . ' WHERE team = :team AND category = :category AND (state = :statenormal OR state = :statearchived)';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':team', $this->Users->team, PDO::PARAM_INT);
        $req->bindValue(':statenormal', State::Normal->value, PDO::PARAM_INT);
        $req->bindValue(':statearchived', State::Archived->value, PDO::PARAM_INT);
        $req->bindParam(':category', $category);
        $this->Db->execute($req);

        return array_column($req->fetchAll(), 'id');
    }

    public function getIdFromUser(int $userid): array
    {
        $sql = 'SELECT id FROM ' . $this->entityType->value . ' WHERE userid = :userid AND (state = :statenormal OR state = :statearchived)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':statenormal', State::Normal->value, PDO::PARAM_INT);
        $req->bindValue(':statearchived', State::Archived->value, PDO::PARAM_INT);
        $req->bindParam(':userid', $userid, PDO::PARAM_INT);
        $this->Db->execute($req);

        return array_column($req->fetchAll(), 'id');
    }

    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->canOrExplode(AccessType::Write);
        return $this->Db->transaction(function () use ($recursive): bool {
            // remove the custom_id upon deletion
            $this->update(new EntityParams('custom_id', ''));
            // delete from pinned too
            new Pins($this)->cleanup();
            $this->Uploads->destroyAll();
            if ($recursive) {
                LinksFactory::getContainersLinks($this)->destroyAll();
            }
            return $this->update(new EntityParams('state', State::Deleted->value));
        });
    }

    public function restore(): bool
    {
        $this->canOrExplode(AccessType::Write);
        $this->Uploads->restoreAll();
        return $this->update(new EntityParams('state', State::Normal->value));
    }

    public function updateExtraFieldsOrdering(ExtraFieldsOrderingParams $params): array
    {
        $this->canOrExplode(AccessType::Write);
        $sql = 'UPDATE ' . $this->entityType->value . ' SET metadata = JSON_SET(metadata, :field, :value) WHERE id = :id';
        $req = $this->Db->prepare($sql);
        foreach ($params->ordering as $ordering => $name) {
            // build jsonPath to field
            $field = sprintf(
                '$.%s.%s.%s',
                MetadataEnum::ExtraFields->value,
                json_encode($name, JSON_HEX_APOS | JSON_THROW_ON_ERROR),
                MetadataEnum::Position->value,
            );
            $req->bindParam(':field', $field);
            $req->bindValue(':value', $ordering, PDO::PARAM_INT);
            $req->bindParam(':id', $this->id, PDO::PARAM_INT);
            $this->Db->execute($req);
        }
        return $this->readOne();
    }

    // Update an entity. A new body is recorded in the revisions once it is saved.
    public function update(ContentParamsInterface $params): bool
    {
        if ($params->getTarget() === 'body' || $params->getTarget() === 'bodyappend') {
            $content = $params->getUnfilteredContent();
            if ($params->getTarget() === 'bodyappend') {
                $content = $this->readColumn('body') . $content;
            }
            $content = $this->entityData['content_type'] === BodyContentType::Markdown->value
                ? Filter::bodyMarkdown($content)
                : Filter::body($content);
        } else {
            $content = $params->getContent();
        }
        if ($params->getTarget() === 'metadatamerge') {
            $content = Mh::mergeMetadataValues($this->readColumn('metadata'), $content);
        }
        // ensure no changes happen on entries with immutable permissions
        // admins of the entity team can override the immutability of an entity's permissions. See #5800
        if ($params->getTarget() === 'canread' || $params->getTarget() === 'canwrite' || $params->getTarget() === 'canread_base' || $params->getTarget() === 'canwrite_base') {
            $immutableKey = str_replace('_base', '', $params->getTarget()) . '_is_immutable';
            if (($this->entityData[$immutableKey] ?? 0) === 1
                && !($this instanceof AbstractTemplateEntity)
                && !$this->Users->isAdminOfTeam($this->entityData['team'])
            ) {
                throw new UnprocessableContentException(_('Cannot modify permissions on entry with immutable permissions.'));
            }
        }
        // also prevent modifying immutability of permissions on concrete entities
        if (str_ends_with($params->getTarget(), '_is_immutable') && $this instanceof AbstractConcreteEntity) {
            throw new UnprocessableContentException(_('Cannot modify permissions immutability settings.'));
        }

        $Changelog = new Changelog($this);
        $Changelog->create($params);
        // getColumn cannot be malicious here because of the previous switch
        $sql = 'UPDATE ' . $this->entityType->value . ' SET ' . Db::quoteIdentifier($params->getColumn()) . ' = :content, lastchangeby = :userid WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':content', $content);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':userid', $this->Users->userData['userid'], PDO::PARAM_INT);
        // custom_id could be used twice unintentionally
        try {
            $res = $this->Db->execute($req);
        } catch (DatabaseErrorException $e) {
            if ($params->getColumn() === 'custom_id' && $e->getErrorCode() === Db::DUPLICATE_CONSTRAINT_ERROR) {
                throw new ImproperActionException(_('Custom ID is already used! Try another one.'));
            }
            throw $e;
        }

        // like deletion, a change of who can access the entry must not leave a working access key with those who saw it before
        if ($this->isAccessChange($params->getColumn(), $content)) {
            new AccessKeyHelper($this->entityType, $this->id)->rotateAccessKey();
        }

        if ($params->getTarget() === 'body' || $params->getTarget() === 'bodyappend') {
            new BodyRevisions($this)->create((string) $content);
            // a later body update in the same request must be compared with this body
            $this->entityData['body'] = $content;
        }
        return $res;
    }

    public function timestamp(): array
    {
        $Config = Config::getConfig();

        // the source data can be in any format, here it defaults to json but can be pdf too
        $dataFormat = ExportFormat::Json;
        // if we do keeex we want to timestamp a pdf so we can keeex it
        // there might be other options impacting this condition later
        if ($Config->configArr['keeex_enabled'] === '1') {
            $dataFormat = ExportFormat::Pdf;
        }

        $zipPath = FsTools::getCacheFile() . '.zip';
        $comment = sprintf(_('Timestamp archive by %s'), $this->Users->userData['fullname']);
        // SciMatic Proof is not an RFC 3161 service: it answers with a signed JSON receipt instead of a token
        if ($Config->configArr['ts_authority'] === 'scimatic') {
            $Maker = $this->getSciMaticProofMaker($Config->configArr, $dataFormat);
            $Maker->timestamp(new CreateUploadFromLocalFile($Maker->getFileName(), $zipPath, $comment, immutable: 1, state: State::Archived));
        } else {
            // select the timestamp service and do the timestamp request to TSA
            $Maker = $this->getTimestampMaker($Config->configArr, $dataFormat);
            $TimestampUtils = $Maker->getTimestampUtils();

            // save the token and data in a zip archive
            $zipName = $Maker->getFileName();
            $Maker->saveTimestamp(
                $TimestampUtils->timestamp(),
                new CreateUploadFromLocalFile($zipName, $zipPath, $comment, immutable: 1, state: State::Archived),
            );
        }

        // decrement the balance
        $Config->decrementTsBalance();

        // clear any request action
        $RequestActions = new RequestActions($this->Users, $this);
        $RequestActions->remove(RequestableAction::Timestamp);

        // the timestamped body must be in the revisions
        new BodyRevisions($this)->create((string) ($this->entityData['body'] ?? ''));

        return $this->readOne();
    }

    protected function idempotentLock(): array
    {
        if ($this->entityData['locked'] === 1) {
            return array();
        }
        return $this->lock();
    }

    protected function copyEntityFrom(
        self $sourceEntity,
        ?string $title = null,
        bool $copyFiles = true,
        array $overrideCreateParams = array(),
        bool $blankExtrafields = true,
    ): int {
        $sourceId = $sourceEntity->id ?? throw new ImproperActionException('No id was set!');
        $fromTemplate = $sourceEntity instanceof AbstractTemplateEntity;
        $toTemplate = $this instanceof AbstractTemplateEntity;

        $source = $sourceEntity->readOne();

        $metadata = $source['metadata'];
        if ($blankExtrafields) {
            // handle the blank_value_on_duplicate attribute on extra fields
            $metadata = new Metadata($source['metadata'])->blankExtraFieldsValueOnDuplicate();
        }

        $createParams = array_replace(array(
            'title' => $title ?? $source['title'],
            'body' => $source['body'],
            'canreadBase' => BasePermissions::from($source[$fromTemplate ? 'canread_target_base' : 'canread_base']),
            'canwriteBase' => BasePermissions::from($source[$fromTemplate ? 'canwrite_target_base' : 'canwrite_base']),
            'canread' => $source[$fromTemplate ? 'canread_target' : 'canread'],
            'canwrite' => $source[$fromTemplate ? 'canwrite_target' : 'canwrite'],
            'canreadIsImmutable' => (bool) $source['canread_is_immutable'],
            'canwriteIsImmutable' => (bool) $source['canwrite_is_immutable'],
            'category' => $source['category'],
            'status' => $source['status'],
            'metadata' => $metadata,
            'hideMainText' => BinaryValue::from($source['hide_main_text']),
            'rating' => $source['rating'],
            'contentType' => BodyContentType::from($source['content_type']),
            'createdFromType' => $sourceEntity->entityType,
            'createdFromId' => $sourceId,
        ), $overrideCreateParams);

        $newId = $this->create(...$createParams);

        $fresh = new $this($this->Users, $newId);

        if ($fromTemplate && $toTemplate) {
            $fresh->patch(Action::Update, array(
                'canread_target' => $source['canread_target'],
                'canwrite_target' => $source['canwrite_target'],
            ));
        }

        // Most link duplication works from the target entity type
        // exception is: entry -> template: links must be read from the concrete source.
        $linkEntity = $toTemplate && !$fromTemplate ? $sourceEntity : $this;

        LinksFactory::getItemsLinks($linkEntity)->duplicate($sourceId, $newId, fromTemplate: $fromTemplate, toTemplate: $toTemplate);
        LinksFactory::getExperimentsLinks($linkEntity)->duplicate($sourceId, $newId, fromTemplate: $fromTemplate, toTemplate: $toTemplate);
        LinksFactory::getCompoundsLinks($linkEntity)->duplicate($sourceId, $newId, fromTemplate: $fromTemplate, toTemplate: $toTemplate);
        LinksFactory::getContainersLinks($linkEntity)->duplicate($sourceId, $newId, fromTemplate: $fromTemplate, toTemplate: $toTemplate);
        $stepsMap = new Steps($sourceEntity)->duplicate($fresh, $sourceId, $newId);
        new Reactions($sourceEntity)->duplicate($fresh);
        // step links in the body point at the source entry and its steps: point them at the copy
        $body = (string) $fresh->entityData['body'];
        if ($stepsMap !== array() && str_contains($body, 'highlightstep')) {
            $newBody = $this->rewriteStepLinks($body, $sourceId, $newId, $stepsMap);
            if ($newBody !== $body) {
                $sql = sprintf('UPDATE %s SET body = :body WHERE id = :id', $this->entityType->value);
                $req = $this->Db->prepare($sql);
                $req->bindValue(':body', $newBody);
                $req->bindValue(':id', $newId, PDO::PARAM_INT);
                $this->Db->execute($req);
                // Uploads->duplicate() below works on this body, keep it in sync
                $fresh->entityData['body'] = $newBody;
            }
        }

        $freshTags = new Tags($fresh);
        foreach (array_column(new Tags($sourceEntity)->readAll(), 'tag') as $tag) {
            $freshTags->postAction(Action::Create, array('tag' => $tag));
        }
        // files shown in the body are always copied, or the copy would display files it doesn't own (#6187)
        $sourceEntity->Uploads->duplicate($fresh, onlyLinkedInBody: !$copyFiles);
        return $newId;
    }

    protected function getTagsHydrationData(array $entityIds): array
    {
        if ($entityIds === array()) {
            return array();
        }

        $placeholders = implode(',', array_fill(0, count($entityIds), '?'));

        $sql = sprintf(
            'SELECT
                t2e.item_id,
                t.id,
                t.tag,
                (ft.tags_id IS NOT NULL) AS is_favorite
            FROM tags2entity AS t2e
            JOIN tags AS t
                ON t.id = t2e.tag_id
            LEFT JOIN favtags2users AS ft
                ON ft.users_id = ?
               AND ft.tags_id = t.id
            WHERE t2e.item_type = ?
              AND t2e.item_id IN (%s)
            ORDER BY t2e.item_id, t.tag',
            $placeholders,
        );

        $stmt = $this->Db->prepare($sql);
        $stmt->execute(array(
            (int) $this->Users->userData['userid'],
            $this->entityType->value,
            ...$entityIds,
        ));

        $tagsByItemId = array();

        foreach ($stmt->fetchAll() as $row) {
            $itemId = (int) $row['item_id'];

            if (!isset($tagsByItemId[$itemId])) {
                $tagsByItemId[$itemId] = array(
                    'tags' => array(),
                    'tags_id' => array(),
                    'tags_decoded' => array(),
                );
            }

            $tagsByItemId[$itemId]['tags'][] = $row['tag'];
            $tagsByItemId[$itemId]['tags_id'][] = (string) $row['id'];
            $tagsByItemId[$itemId]['tags_decoded'][] = array(
                'id' => (int) $row['id'],
                'tag' => $row['tag'],
                'is_favorite' => (bool) $row['is_favorite'],
            );
        }

        return $tagsByItemId;
    }

    protected function hydrateTags(array $entities): array
    {
        $entityIds = array_map(static fn(array $entity): int => (int) $entity['id'], $entities);
        $tagsByItemId = $this->getTagsHydrationData($entityIds);

        foreach ($entities as &$entity) {
            unset($entity['metadata_search']);
            $itemId = (int) $entity['id'];
            $tagData = $tagsByItemId[$itemId] ?? null;

            if ($tagData === null) {
                $entity['tags'] = null;
                $entity['tags_id'] = null;
                $entity['tags_decoded'] = array();
                continue;
            }

            $entity['tags'] = implode('|', $tagData['tags']);
            $entity['tags_id'] = implode(',', $tagData['tags_id']);
            $entity['tags_decoded'] = $tagData['tags_decoded'];
        }
        unset($entity);

        return $entities;
    }

    /**
     * Add the values of the custom fields requested with extra_fields[] to each entity,
     * so they can be displayed as additional columns in the show mode table.
     * The requested names are turned into a generated JSON_TABLE, so they are bound as a parameter
     * and matched exactly against the keys of metadata.extra_fields (JSON paths are case sensitive).
     * This runs on the already selected entities, so it doesn't change filtering, ordering or permissions.
     */
    protected function hydrateExtraFields(array $entities, QueryParamsInterface $displayParams): array
    {
        $names = $displayParams->getExtraFieldsColumns();
        if (empty($names) || empty($entities)) {
            return $entities;
        }

        $entityIds = array_map(static fn(array $entity): int => (int) $entity['id'], $entities);
        $sql = sprintf(
            'SELECT entity.id, requested.field_name,
                JSON_EXTRACT(entity.metadata, CONCAT(\'$.extra_fields.\', JSON_QUOTE(requested.field_name))) AS field
            FROM %s AS entity
            JOIN JSON_TABLE(
                CAST(:names AS JSON),
                \'$[*]\' COLUMNS (field_name VARCHAR(%d) PATH \'$\')
            ) AS requested
            WHERE entity.id IN (%s)',
            $this->entityType->value,
            DisplayParams::MAX_EXTRA_FIELD_NAME_LENGTH,
            implode(',', $entityIds),
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':names', json_encode($names, JSON_THROW_ON_ERROR));
        $this->Db->execute($req);

        $valuesById = array();
        foreach ($req->fetchAll() as $row) {
            $field = json_decode((string) $row['field'], true);
            if (!is_array($field)) {
                continue;
            }
            $valuesById[(int) $row['id']][(string) $row['field_name']] = $this->formatExtraFieldForTable($field);
        }

        foreach ($entities as &$entity) {
            // cast to object so it is always a JSON object, even if empty or with numeric keys
            $entity['extra_fields_values'] = (object) ($valuesById[(int) $entity['id']] ?? array());
        }
        unset($entity);

        return $entities;
    }

    protected function hydrateTag(array $entity): array
    {
        unset($entity['metadata_search']);
        $itemId = (int) $entity['id'];
        $tagsByItemId = $this->getTagsHydrationData(array($itemId));
        $tagData = $tagsByItemId[$itemId] ?? null;

        if ($tagData === null) {
            $entity['tags'] = null;
            $entity['tags_id'] = null;
            $entity['tags_decoded'] = array();
            return $entity;
        }

        $entity['tags'] = implode('|', $tagData['tags']);
        $entity['tags_id'] = implode(',', $tagData['tags_id']);
        $entity['tags_decoded'] = $tagData['tags_decoded'];

        return $entity;
    }

    protected function getSurroundingBookers(): array
    {
        return array();
    }

    // record the creation in the changelog, possibly with info about provenance
    protected function addCreationToChangelog(int $newId, ?EntityType $createdFromType, ?int $createdFromId): bool
    {
        $newEntity = new $this($this->Users, $newId);
        $Changelog = new Changelog($newEntity);
        $entityType = ucfirst($this->entityType->toGenre());
        $log = sprintf('%s was created', $entityType);
        if ($createdFromType !== null && $createdFromId !== null) {
            $link = sprintf(
                '<a href="%s?mode=view&amp;id=%d">%s #%d</a>',
                $createdFromType->toPage(),
                $createdFromId,
                ucfirst($createdFromType->toGenre()),
                $createdFromId,
            );
            $log = sprintf('%s was created from %s', $entityType, $link);
        }
        return $Changelog->create(new ContentParams('created', $log));
    }

    abstract protected function getCreatePermissionKey(): string;

    protected function getCreatePermissionFromTeam(array $teamConfigArr): bool
    {
        return $teamConfigArr[$this->getCreatePermissionKey()] === 1;
    }

    protected function getSqlBuilder(): SqlBuilderInterface
    {
        return new EntitySqlBuilder($this);
    }

    protected function checkToggleLockPermissions(): void
    {
        $this->getPermissions();
        // if the entry is locked, only an admin of the entity team or the locker can unlock it
        // it is no longer necessary to be an admin or owner to lock something
        if ($this->entityData['locked'] === 1 && (!$this->Users->isAdminOfTeam($this->entityData['team']) && $this->entityData['lockedby'] !== $this->Users->userData['userid'])) {
            throw new ImproperActionException(_("You don't have the rights to lock/unlock this."));
        }
    }

    protected function checkUnlockPermissions(): void
    {
        if (!$this->Users->isAdminOfTeam($this->entityData['team']) && ($this->entityData['lockedby'] !== $this->Users->userData['userid'])) {
            // Get the first name of the locker to show in error message
            $sql = 'SELECT firstname FROM users WHERE userid = :userid';
            $req = $this->Db->prepare($sql);
            $req->bindParam(':userid', $this->entityData['lockedby'], PDO::PARAM_INT);
            $this->Db->execute($req);
            $firstname = $req->fetchColumn();
            if (is_bool($firstname) || $firstname === null) {
                throw new ImproperActionException('Could not find the firstname of the locker!');
            }
            throw new ImproperActionException(
                sprintf(_("This experiment was locked by %s. You don't have the rights to unlock this."), $firstname)
            );
        }
    }

    protected function getPermissions(): AccessPermissions
    {
        if ($this->bypassWritePermission) {
            return new AccessPermissions(read: true, write: true);
        }
        if ($this->bypassReadPermission) {
            return new AccessPermissions(read: true);
        }
        // make sure entityData is filled
        if (empty($this->entityData)) {
            $this->readOne();
        }

        return new Permissions($this->Users, $this->entityData)->forEntity();
    }

    protected function bloxberg(): array
    {
        $configArr = Config::getConfig()->configArr;
        $HttpGetter = new HttpGetter(new Client(), $configArr['proxy'], !Env::asBool('DEV_MODE'));
        $Maker = new MakeBloxberg(
            $this->Users,
            $this,
            $configArr,
            $HttpGetter,
        );
        $Maker->timestamp();
        return $this->readOne();
    }

    protected function getTimestampMaker(array $config, ExportFormat $dataFormat): MakeTrustedTimestampInterface
    {
        return match ($config['ts_authority']) {
            'dfn' => new MakeDfnTimestamp($this->Users, $this, $config, $dataFormat),
            'dgn' => new MakeDgnTimestamp($this->Users, $this, $config, $dataFormat),
            'universign' => Env::asBool('DEV_MODE') ? new MakeUniversignTimestampDev($this->Users, $this, $config, $dataFormat) : new MakeUniversignTimestamp($this->Users, $this, $config, $dataFormat),
            'digicert' => new MakeDigicertTimestamp($this->Users, $this, $config, $dataFormat),
            'dtrust' => new MakeDtrustTimestamp($this->Users, $this, $config, $dataFormat),
            'sectigo' => new MakeSectigoTimestamp($this->Users, $this, $config, $dataFormat),
            'globalsign' => new MakeGlobalSignTimestamp($this->Users, $this, $config, $dataFormat),
            'evidency' => Env::asBool('DEV_MODE') ? new MakeEvidencyTimestampDev($this->Users, $this, $config, $dataFormat) : new MakeEvidencyTimestamp($this->Users, $this, $config, $dataFormat),
            'deltablot' => new MakeDeltablotTimestamp($this->Users, $this, $config, $dataFormat),
            'custom' => new MakeCustomTimestamp($this->Users, $this, $config, $dataFormat),
            default => throw new ImproperActionException('Incorrect timestamp authority configuration.'),
        };
    }

    protected function getSciMaticProofMaker(array $config, ExportFormat $dataFormat): MakeSciMaticProof
    {
        $HttpGetter = new HttpGetter(new Client(), $config['proxy'], !Env::asBool('DEV_MODE'));
        return new MakeSciMaticProof($this->Users, $this, $config, $dataFormat, $HttpGetter);
    }

    protected function sign(string $passphrase, Meaning $meaning): array
    {
        $Sigkeys = new SignatureHelper($this->Users);
        $Maker = new MakeFullJson(array($this));
        $message = $Maker->getFileContent();
        $signature = $Sigkeys->serializeSignature($this->Users->userData['sig_privkey'], $passphrase, $message, $meaning);
        $SigKeys = new SigKeys($this->Users);
        $SigKeys->touch();
        // create an immutable comment
        $Comments = new ImmutableComments($this);
        $comment = sprintf(_('Signed by %s (%s)'), $this->Users->userData['fullname'], $meaning->name);
        $Comments->postAction(Action::Create, array('comment' => $comment));
        // save the signature and data in a zip archive
        $zipPath = FsTools::getCacheFile() . '.zip';
        $ZipArchive = new ZipArchive();
        $ZipArchive->open($zipPath, ZipArchive::CREATE);
        $ZipArchive->addFromString('data.json.minisig', $signature);
        $ZipArchive->addFromString('data.json', $message);
        $ZipArchive->addFromString('key.pub', $this->Users->userData['sig_pubkey']);
        $ZipArchive->addFromString('verify.sh', "#!/bin/sh\nminisign -H -V -p key.pub -m data.json\n");
        $ZipArchive->close();
        $comment = sprintf(_('Signature archive by %s (%s)'), $this->Users->userData['fullname'], $meaning->name);
        $this->Uploads->create(new CreateUploadFromLocalFile('signature archive.zip', $zipPath, $comment, immutable: 1, state: State::Archived));
        // update the helper columns
        $sql = 'UPDATE ' . $this->entityType->value . ' SET signature_count = signature_count + 1, last_signed_at = NOW(), last_signed_by = :signer WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':signer', $this->Users->getUserid(), PDO::PARAM_INT);
        $req->bindValue(':id', $this->id ?? 0, PDO::PARAM_INT);
        $this->Db->execute($req);

        // record the action in the changelog
        $Changelog = new Changelog($this);
        $Changelog->create(new ContentParams('signature', 'Entity was signed'));

        $RequestActions = new RequestActions($this->Users, $this);
        $RequestActions->remove(RequestableAction::Sign);
        AuditLogs::create(new SignatureCreated($this->Users->userData['userid'], $this->id ?? 0, $this->entityType));
        // the signed body must be in the revisions
        new BodyRevisions($this)->create((string) ($this->entityData['body'] ?? ''));
        return $this->readOne();
    }

    protected function getCurrentHighestCustomId(int $category): int
    {
        $sql = 'SELECT custom_id FROM ' . $this->entityType->value . ' WHERE category = :category AND custom_id IS NOT NULL ORDER BY custom_id DESC LIMIT 1';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':category', $category, PDO::PARAM_INT);
        $this->Db->execute($req);
        return (int) $req->fetchColumn();
    }

    // figure out the next custom id for our entity
    protected function getNextIdempotentCustomId(): int
    {
        if ($this->entityData['category'] === null) {
            throw new ImproperActionException(_('A category is required to fetch the next Custom ID'));
        }
        // start by setting our current custom_id null to get idempotency
        $this->update(new EntityParams('custom_id', null));
        return $this->getCurrentHighestCustomId($this->entityData['category']) + 1;
    }

    /**
     * This function exists for backward compatibility for older permissions
     * JSON with base key. It allows extracting the base param from that JSON.
     * Base permission is now in a dedicated parameter.
     */
    protected function getCanBaseFromJson(?string $can, BasePermissions $default): BasePermissions
    {
        if ($can === null) {
            return $default;
        }
        $decoded = json_decode($can, true, 3);
        if (array_key_exists('base', $decoded)) {
            return BasePermissions::tryFrom($decoded['base']) ?? $default;
        }
        return $default;
    }

    protected function enforceTemplate(array $teamConfigArr): void {}

    private function canSeeDeleted(AccessPermissions $permissions): bool
    {
        if ($this->Users instanceof AnonymousUser) {
            return false;
        }
        return $permissions->write || (int) $this->entityData['userid'] === $this->Users->getUserid();
    }

    // an empty list means no state filter at all, so deleted entries can be returned too
    private function statesIncludeDeleted(QueryParamsInterface $displayParams): bool
    {
        $states = $displayParams->getStates();
        return $states === array() || in_array(State::Deleted, $states, true);
    }

    private function canUseDefaultReadFastPath(
        QueryParamsInterface $displayParams,
        bool $extended,
        string $searchJoinSql,
        bool $withCompounds,
        bool $withUploads,
    ): bool {
        return $displayParams instanceof DisplayParams
            && !($this->Users instanceof AnonymousUser)
            && !$extended
            && $searchJoinSql === ''
            && !$displayParams->hasUserQuery()
            && !$displayParams->isFull()
            && $displayParams->getRelatedOrigin() === null
            && !$withCompounds
            && !$withUploads
            && $this->filterSql === ''
            && $displayParams->orderby === Orderby::Lastchange
            && $displayParams->sort === Sort::Desc
            && $displayParams->getLimit() > 0;
    }

    /**
     * This function exists so that default page load with no search is fast
     */
    private function readShowDefaultPage(
        QueryParamsInterface $displayParams,
        EntitySqlBuilder $EntitySqlBuilder,
        string $displayFilterSql,
        string $can,
    ): array {
        $pageSql = $EntitySqlBuilder->getReadPageSql(
            $displayFilterSql,
            $displayParams->getStatesSql('entity'),
            $can,
            $displayParams->getLimit(),
            $displayParams->getOffset(),
            $displayParams->getSkipOrderPinned(),
            $this->statesIncludeDeleted($displayParams),
        );
        $sql = sprintf(
            '%s INNER JOIN (%s) AS page
                ON page.id = entity.id
            ORDER BY page.is_pinned DESC, page.modified_at DESC, page.id DESC',
            $EntitySqlBuilder->getReadSqlBeforeWhere(withWriteAccess: true),
            $pageSql,
        );

        $req = $this->Db->prepare($sql);
        $userid = $this->Users->getUserid();
        $req->bindParam(':userid', $userid, PDO::PARAM_INT);
        $displayParams->bindFilterValues($req);
        $this->Db->execute($req);

        return $this->hydrateTags($req->fetchAll());
    }

    /**
     * Flatten an extra field into something a table cell can display, sort and filter
     */
    private function formatExtraFieldForTable(array $field): array
    {
        $value = $field[MetadataEnum::Value->value] ?? '';
        // keep the individual values for rendering (links, checkboxes), the joined text is used for sorting and filtering
        $values = array_map(
            static fn(mixed $item): string => is_scalar($item) ? (string) $item : '',
            is_array($value) ? array_values($value) : array($value),
        );
        $type = $field[MetadataEnum::Type->value] ?? 'text';
        $unit = $field['unit'] ?? '';
        return array(
            'value' => implode(', ', $values),
            'values' => $values,
            'unit' => is_scalar($unit) ? (string) $unit : '',
            'type' => is_string($type) ? $type : 'text',
        );
    }

    private function addSimpleQueryBindValues(string $query): void
    {
        // always bound: every query searches a substring of the title and a prefix of the elabid
        $this->extendedValues[] = array(
            'param' => ':simpleQuery',
            'value' => '%' . $query . '%',
        );
        $this->extendedValues[] = array(
            'param' => ':simpleQueryPrefix',
            'value' => $query . '%',
        );
        $this->extendedValues[] = array(
            'param' => ':simpleQueryExact',
            'value' => $query,
        );
        if (ctype_digit($query)) {
            $this->extendedValues[] = array(
                'param' => ':simpleQueryCustomId',
                'value' => $query,
                'type' => PDO::PARAM_INT,
            );
        }
        $this->extendedValues[] = array(
            'param' => ':simpleQueryFulltext',
            'value' => $this->toBooleanFulltextQuery($query),
        );
        foreach ($this->getMixedLengthWords($query) as $index => $word) {
            $this->extendedValues[] = array(
                'param' => ':simpleQueryWord' . $index,
                'value' => '%' . addcslashes($word, '\\%_') . '%',
            );
        }
    }

    /**
     * Order the results of a simple search by how well the title matches, instead of the sort parameter (#7360):
     * exact title, then title starting with the query, then title containing it, then entries that only match
     * in the body, elabid or custom fields. Among title matches, shorter titles come first as the query covers
     * more of them. Remaining ties: newest first. Pinned entries are not moved to the top, as they would push
     * the best matches down. The collation ignores case and accents, so "quantum" is an exact match for "Quantum".
     */
    private function getRelevanceOrderSql(QueryParamsInterface $displayParams): string
    {
        $sql = 'ORDER BY
            CASE
                WHEN entity.title = :simpleQueryExact THEN 0
                WHEN entity.title LIKE :simpleQueryPrefix THEN 1
                WHEN entity.title LIKE :simpleQuery THEN 2
                ELSE 3
            END,
            CASE WHEN entity.title LIKE :simpleQuery THEN CHAR_LENGTH(entity.title) ELSE 0 END,
            entity.modified_at DESC,
            entity.id DESC';
        if ($displayParams->getLimit() > 0) {
            $sql .= sprintf(' LIMIT %d OFFSET %d', $displayParams->getLimit(), $displayParams->getOffset());
        }
        return $sql;
    }

    private function isAdvancedSearchQuery(string $query): bool
    {
        return preg_match(
            '/(?:^|\s)(?:attachment|author|body|category|custom_id|date|elabid|extrafield|group|id|locked|owner|rating|state|status|tag|timestamped|timestamped_at|created_at|locked_at|title|visibility):/i',
            $query,
        ) === 1
            || preg_match('/\b(?:AND|OR|NOT)\b|[()!&|"\']/', $query) === 1;
    }

    // read only one column from an entity without calling the full entity
    private function readColumn(string $column): string
    {
        $sql = 'SELECT ' . $column . ' FROM ' . $this->entityType->value . ' WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return (string) $req->fetchColumn();
    }

    private function getEntitySimpleQuerySql(string $query, string $table): string
    {
        $sql = sprintf(
            'SELECT search_entity.id
            FROM %1$s AS search_entity
            WHERE MATCH(search_entity.title, search_entity.body, search_entity.elabid, search_entity.metadata_search)
                AGAINST (:simpleQueryFulltext IN BOOLEAN MODE)',
            $table,
        );
        // the short parts of a word like 12658384-3 are left out of the fulltext query (see toBooleanFulltextQuery),
        // so the whole word is checked here instead. The MATCH above already narrowed the rows to the few containing
        // the long parts, so this LIKE on the body stays cheap (#7912).
        foreach (array_keys($this->getMixedLengthWords($query)) as $index) {
            $sql .= sprintf(
                ' AND (search_entity.title LIKE :simpleQueryWord%1$d
                    OR search_entity.body LIKE :simpleQueryWord%1$d
                    OR search_entity.elabid LIKE :simpleQueryWord%1$d
                    OR search_entity.metadata_search LIKE :simpleQueryWord%1$d)',
                $index,
            );
        }

        // only look at custom_id for integer queries: MySQL casts a string like "81-30-1" (a CAS number) to 81
        if (ctype_digit($query)) {
            $sql .= sprintf(
                ' UNION
                SELECT search_entity.id
                FROM %1$s AS search_entity
                WHERE search_entity.custom_id = :simpleQueryCustomId',
                $table,
            );
        }

        // FULLTEXT only matches whole words or word starts, which is fine for the body but surprising for
        // the title, where users expect "uantum" to find "Quantum" (#7360). A leading wildcard can't seek,
        // so this scans the idx_<table>_title_elabid covering index: a few MB instead of every row with its body.
        // The elabid only gets a prefix match: a substring LIKE there doubles the scan cost, and pasting the start
        // of an elabid is how it is searched in practice.
        $sql .= sprintf(
            ' UNION
            SELECT search_entity.id
            FROM %1$s AS search_entity
            WHERE search_entity.title LIKE :simpleQuery
                OR search_entity.elabid LIKE :simpleQueryPrefix',
            $table,
        );

        if ($this->hasShortFulltextToken($query)) {
            $sql .= sprintf(
                ' UNION
                SELECT search_entity.id
                FROM %1$s AS search_entity
                WHERE search_entity.date LIKE :simpleQuery
                    OR search_entity.metadata_search LIKE :simpleQuery',
                $table,
            );
        }

        return $sql;
    }

    private function needsCompoundsJoin(string $displayFilterSql): bool
    {
        return $this->sqlReferencesCompounds($this->extendedFilter)
            || $this->sqlReferencesCompounds($this->filterSql)
            || $this->sqlReferencesCompounds($displayFilterSql);
    }

    // joining uploads is expensive, so only do it when the query searches attachments
    private function needsUploadsJoin(): bool
    {
        return str_contains($this->extendedFilter, 'uploads.');
    }

    private function sqlReferencesCompounds(string $sql): bool
    {
        return str_contains($sql, 'compounds.')
            || str_contains($sql, 'compoundslinks.');
    }

    private function handleCanUpdate(array $params, AccessType $type): void
    {
        Guard::ensureRequiredKeysPresent(array('can', 'can_base'), $params);
        $key = $type->value;
        $this->update(new EntityParams($key, (string) $params['can']));
        $this->update(new EntityParams($key . '_base', (int) $params['can_base']));
    }

    // is this update changing the read or write permissions, the owner or the team of the entry
    private function isAccessChange(string $column, mixed $content): bool
    {
        if (!in_array($column, array('canread', 'canread_base', 'canwrite', 'canwrite_base', 'team', 'userid'), true)) {
            return false;
        }
        $previous = $this->entityData[$column] ?? null;
        if ($previous === null) {
            return true;
        }
        if ($column === 'canread' || $column === 'canwrite') {
            // the stored json can be formatted differently than the submitted one
            return json_decode((string) $previous, true) != json_decode((string) $content, true);
        }
        return (string) $previous !== (string) $content;
    }

    private function updateOwnership(int $userid, int $destinationTeam): void
    {
        if (!$this->canTransferOwnership()) {
            throw new ForbiddenException(_(
                'Only the owner or an administrator of the entity team can transfer ownership.'
            ));
        }

        // moving the entry out of its team requires admin rights in the destination team, or sysadmin
        // isAdmin only reflects the team the requester is logged in, so it cannot authorize another team
        if ($destinationTeam !== (int) $this->entityData['team']
            && !$this->Users->isSysadmin()
            && !$this->Users->isAdminOfTeam($destinationTeam)
        ) {
            throw new ForbiddenException(_('You cannot change the team parameter for ownership. Only an administrator can perform cross-team transfers.'));
        }
        $teamsHelper = new TeamsHelper($destinationTeam);
        // target user must belong to destination team
        if (!$teamsHelper->isUserInTeam($userid)) {
            throw new UnprocessableContentException(_('The selected user is not a member of your team or the specified target team.'));
        }
        // we might lose read access after the transfer, so don't readOne() after patch()
        $this->readAfterPatch = false;
        $this->update(new EntityParams('userid', $userid));
        $this->update(new EntityParams('team', $destinationTeam));
        // transfer uploads, too
        $this->Uploads->transferOwnership($userid);
    }

    private function addToExtendedFilter(string $extendedFilter, array $extendedValues = array()): void
    {
        $this->extendedFilter .= $extendedFilter . ' ';
        $this->extendedValues = array_merge($this->extendedValues, $extendedValues);
    }

    // Update only one field in the metadata json
    private function updateJsonField(string $key, string|array|int|float $value): bool
    {
        // the value can come with labels and ontology term IRIs: {"value": [...], "value_labels": [...], "value_iri": [...]}
        $hasValueLabels = is_array($value) && array_key_exists('value_labels', $value);
        $hasValueIri = is_array($value) && array_key_exists(OntologyMetadata::VALUE_IRI, $value);
        $valueLabels = null;
        $providedIri = null;
        if (is_array($value) && ($hasValueLabels || $hasValueIri)) {
            if (!array_key_exists('value', $value)) {
                throw new ImproperActionException(sprintf(_('Metadata field %s contains an invalid value.'), $key));
            }
            $valueLabels = $value['value_labels'] ?? null;
            if ($valueLabels !== null && !self::isListOfStrings($valueLabels)) {
                throw new ImproperActionException(sprintf(_('Metadata field %s has invalid value labels.'), $key));
            }
            $providedIri = $value[OntologyMetadata::VALUE_IRI] ?? null;
            $value = $value['value'];
        }

        $extraFields = new Metadata($this->entityData['metadata'] ?? null)->getExtraFields();
        if (!array_key_exists($key, $extraFields)) {
            throw new ImproperActionException(sprintf(_('Invalid metadata field %s.'), $key));
        }
        $value = Mh::validateAndNormalizeMetadataValue(
            $key,
            $extraFields[$key],
            $value,
            preserveNumericTypes: true,
        );
        if ($hasValueLabels && $valueLabels !== null) {
            $valueCount = is_array($value) ? count($value) : 1;
            if (count($valueLabels) > $valueCount) {
                throw new ImproperActionException(sprintf(_('Metadata field %s has invalid value labels.'), $key));
            }
        }
        // the IRI of an ontology term is stored next to its human-readable label, kept in value
        $touchesValueIri = $hasValueIri || OntologyMetadata::hasOntologyValues($extraFields[$key]);
        $valueIri = $touchesValueIri
            ? OntologyMetadata::resolveValueIri($key, $extraFields[$key], $value, $hasValueIri, $providedIri)
            : null;

        $Changelog = new Changelog($this);
        $valueAsString = is_array($value) ? implode(', ', $value) : (string) $value;

        // Either ExperimentsLinks or ItemsLinks could be used here.
        // Check every value independently so arrays cannot bypass the self-link protection.
        $values = is_array($value) ? $value : array($value);
        foreach ($values as $targetId) {
            if (
                $this->id === intval((string) $targetId)
                && $this->ExperimentsLinks->isSelfLinkViaMetadata($key, (string) $targetId)
            ) {
                throw new ImproperActionException(_('Linking an item to itself is not allowed. Please select a different target.'));
            }
        }

        $Changelog->create(new ContentParams('metadata_' . $key, $valueAsString));

        // The CAST as json is necessary to avoid double encoding. Labels and IRIs
        // are updated in the same SQL expression as the value, so a concurrent
        // metadata change cannot leave them out of sync with it.
        $metadataExpression = 'JSON_SET(metadata, :field, CAST(:value AS JSON))';
        $binds = array(
            ':field' => self::extraFieldPath($key, 'value'),
            ':value' => json_encode($value, JSON_HEX_APOS | JSON_THROW_ON_ERROR),
        );
        // placeholder => [property, new value or null to remove it]
        $siblings = array();
        if ($hasValueLabels) {
            $siblings['labels'] = array('value_labels', $valueLabels);
        }
        if ($touchesValueIri) {
            $siblings['iri'] = array(OntologyMetadata::VALUE_IRI, $valueIri);
        }
        foreach ($siblings as $placeholder => [$property, $siblingValue]) {
            $binds[':' . $placeholder . 'Field'] = self::extraFieldPath($key, $property);
            if ($siblingValue === null) {
                $metadataExpression = sprintf('JSON_REMOVE(%s, :%sField)', $metadataExpression, $placeholder);
                continue;
            }
            $metadataExpression = sprintf('JSON_SET(%1$s, :%2$sField, CAST(:%2$s AS JSON))', $metadataExpression, $placeholder);
            $binds[':' . $placeholder] = json_encode($siblingValue, JSON_HEX_APOS | JSON_THROW_ON_ERROR);
        }

        $sql = 'UPDATE ' . $this->entityType->value . ' SET metadata = ' . $metadataExpression . ' WHERE id = :id';
        $req = $this->Db->prepare($sql);
        foreach ($binds as $param => $bindValue) {
            $req->bindValue($param, $bindValue);
        }
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    // JSON path to a property of an extra field: the name is quoted as it can contain dots or spaces
    private static function extraFieldPath(string $key, string $property): string
    {
        return sprintf(
            '$.%s.%s.%s',
            MetadataEnum::ExtraFields->value,
            json_encode($key, JSON_HEX_APOS | JSON_THROW_ON_ERROR),
            $property,
        );
    }

    private static function isListOfStrings(mixed $value): bool
    {
        if (!is_array($value) || !array_is_list($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                return false;
            }
        }
        return true;
    }

    private function bindExtendedValues(PDOStatement $req): void
    {
        foreach ($this->extendedValues as $bindValue) {
            $req->bindValue($bindValue['param'], $bindValue['value'], $bindValue['type'] ?? PDO::PARAM_STR);
        }
    }

    private function getSimpleQueryJoin(string $query): string
    {
        return sprintf(
            'STRAIGHT_JOIN (
            %1$s
            UNION
            SELECT c2e_search.entity_id AS id
            FROM compounds2%2$s AS c2e_search
            INNER JOIN compounds AS cmp_search
                ON cmp_search.id = c2e_search.compound_id
            WHERE (%3$s)%4$s
        ) AS search_ids
            ON search_ids.id = entity.id',
            $this->getEntitySimpleQuerySql($query, $this->entityType->value),
            $this->entityType->value,
            $this->getCompoundsSimpleQuerySql($query),
            // only find an entry from the compounds the requester can read
            new CompoundPermissions($this->Users)->getCanFilter('cmp_search'),
        );
    }

    private function getCompoundsSimpleQuerySql(string $query): string
    {
        if ($this->hasShortFulltextToken($query)) {
            return 'cmp_search.cas_number LIKE :simpleQuery
                OR cmp_search.ec_number LIKE :simpleQuery
                OR cmp_search.name LIKE :simpleQuery
                OR cmp_search.iupac_name LIKE :simpleQuery
                OR cmp_search.inchi_key LIKE :simpleQuery
                OR cmp_search.molecular_formula LIKE :simpleQuery';
        }

        return 'MATCH(
            cmp_search.cas_number,
            cmp_search.ec_number,
            cmp_search.name,
            cmp_search.iupac_name,
            cmp_search.inchi_key,
            cmp_search.molecular_formula
        ) AGAINST (:simpleQueryFulltext IN BOOLEAN MODE)';
    }

    private function hasShortFulltextToken(string $value): bool
    {
        foreach ($this->getWords($value) as $word) {
            foreach ($this->splitFulltextWord($word) as $part) {
                if ($this->isShortFulltextToken($part)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function toBooleanFulltextQuery(string $value): string
    {
        $tokens = array();
        foreach ($this->getWords($value) as $word) {
            $parts = $this->splitFulltextWord($word);
            // a word like 12658384-3 is indexed as 12658384 and 3, but 3 is below innodb_ft_min_token_size so it is not
            // in the index: requiring it would only match entries that happen to have another word starting with 3.
            // Keep the long parts only; getEntitySimpleQuerySql() then checks the whole word (#7912).
            if ($this->hasMixedLengthParts($parts)) {
                $parts = array_filter($parts, fn(string $part): bool => !$this->isShortFulltextToken($part));
            }
            $tokens = array_merge($tokens, $parts);
        }

        return implode(' ', array_map(static fn(string $token): string => '+' . $token . '*', $tokens));
    }

    /**
     * Words of the query that the fulltext index splits into long and short parts, like 12658384-3
     *
     * @return list<string>
     */
    private function getMixedLengthWords(string $value): array
    {
        $words = array();
        foreach ($this->getWords($value) as $word) {
            // Ignore surrounding fulltext operators but keep separators inside identifiers like 12658384-3.
            $word = trim($word, '+-><()~*"@');
            if ($this->hasMixedLengthParts($this->splitFulltextWord($word)) && !in_array($word, $words, true)) {
                $words[] = $word;
            }
        }
        return $words;
    }

    /**
     * @param list<string> $parts
     */
    private function hasMixedLengthParts(array $parts): bool
    {
        $shortParts = array_filter($parts, fn(string $part): bool => $this->isShortFulltextToken($part));
        return $shortParts !== array() && count($shortParts) < count($parts);
    }

    /**
     * @return list<string>
     */
    private function getWords(string $value): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($value)) ?: array(), static fn(string $word): bool => $word !== ''));
    }

    /**
     * @return list<string>
     */
    private function splitFulltextWord(string $word): array
    {
        $word = preg_replace('/[+\-><()~*"@]+/', ' ', $word) ?? '';
        return array_values(array_filter(explode(' ', trim($word)), static fn(string $part): bool => $part !== ''));
    }

    private function isShortFulltextToken(string $token): bool
    {
        return strlen($token) < 3;
    }

    private function processExtendedQuery(string $extendedQuery): void
    {
        $TeamGroups = new TeamGroups($this->Users);
        $advancedQuery = new AdvancedSearchQuery($extendedQuery, new VisitorParameters(
            $this->entityType->value,
            $TeamGroups->readGroupsWithUsersFromUser(),
        ));
        $whereClause = $advancedQuery->getWhereClause();
        if ($whereClause) {
            $this->addToExtendedFilter($whereClause['where'], $whereClause['bindValues']);
        }
        $searchError = $advancedQuery->getException();
        if (!empty($searchError)) {
            throw new ImproperActionException('Error with extended search: ' . $searchError);
        }
    }

    // Check user permissions to create templates (team level)
    private function guardTemplateCreation(): void
    {
        // admins are always allowed
        if ($this->Users->isAdmin) {
            return;
        }
        $teamConfigArr = new Teams($this->Users, $this->Users->team)->readOne();
        if ($this->getCreatePermissionFromTeam($teamConfigArr) === false) {
            throw new ForbiddenException();
        }
    }

    private function appendAccessKeyToDownloadUrls(
        string $html,
        string $accessKey,
    ): string {
        return preg_replace_callback(
            '~\b(src|href)=(["\'])(/?app/download\.php\?[^"\']*)\2~i',
            static function (array $matches) use ($accessKey): string {
                $url = $matches[3];

                if (
                    preg_match(
                        '/(?:[?&]|&amp;)access_key=/',
                        $url,
                    ) === 1
                ) {
                    return $matches[0];
                }

                return $matches[1]
                    . '='
                    . $matches[2]
                    . $url
                    . '&amp;access_key='
                    . rawurlencode($accessKey)
                    . $matches[2];
            },
            $html,
        ) ?? $html;
    }

    /**
     * Point step links in a copied body (?mode=view&id=X&highlightstep=Y#step_view_Y) at the new entry and its new steps
     * Only relative links (href or markdown target starting with ?mode=view) are rewritten: a link with a page
     * (templates.php?..., database.php?...) still points at that page and is left as is
     *
     * @param array<int, int> $stepsMap source step id => new step id
     */
    private function rewriteStepLinks(string $body, int $sourceId, int $newId, array $stepsMap): string
    {
        return preg_replace_callback(
            '/((?:href=["\']|\\]\\()\\?mode=view&(?:amp;)?)id=(\\d+)(&(?:amp;)?highlightstep=)(\\d+)(#step_view_)(\\d+)/',
            function (array $m) use ($sourceId, $newId, $stepsMap): string {
                $stepId = (int) $m[4];
                if ((int) $m[2] !== $sourceId || !isset($stepsMap[$stepId]) || (int) $m[6] !== $stepId) {
                    return $m[0];
                }
                $newStepId = $stepsMap[$stepId];
                return $m[1] . 'id=' . $newId . $m[3] . $newStepId . $m[5] . $newStepId;
            },
            $body,
        ) ?? $body;
    }
}
