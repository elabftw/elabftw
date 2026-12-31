<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Import;

use DateTimeImmutable;
use Elabftw\Elabftw\Compound;
use Elabftw\Elabftw\CreateUploadFromFs;
use Elabftw\Elabftw\Metadata;
use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BodyContentType;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\ExtraFieldReference;
use Elabftw\Enums\FileFromString;
use Elabftw\Enums\GhsSignalWord;
use Elabftw\Enums\State;
use Elabftw\Exceptions\CompoundNotAccessibleException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Factories\LinksFactory;
use Elabftw\Hash\FileHash;
use Elabftw\Make\MakeEln;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\AbstractTemplateEntity;
use Elabftw\Models\Comments;
use Elabftw\Models\Compounds;
use Elabftw\Models\ImmutableComments;
use Elabftw\Models\StepGroups;
use Elabftw\Models\Steps;
use Elabftw\Models\Reactions;
use Elabftw\Models\Tags;
use Elabftw\Models\Changelog;
use Elabftw\Models\Config;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\UploadGroups;
use Elabftw\Models\Uploads;
use Elabftw\Models\Users\ExistingUser;
use Elabftw\Models\Users\Users;
use Elabftw\Params\CommentParam;
use Elabftw\Params\ContentParams;
use Elabftw\Params\EntityParams;
use Elabftw\Params\TagParam;
use Elabftw\Services\Filter;
use JsonException;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Override;
use PDO;
use ZipArchive;

use function array_column;
use function array_map;
use function array_filter;
use function array_find;
use function array_intersect_key;
use function array_is_list;
use function array_merge;
use function array_unique;
use function array_values;
use function basename;
use function is_array;
use function json_decode;
use function min;
use function rawurlencode;
use function sprintf;
use function strtr;
use function _;
use function array_key_exists;
use function count;
use function ctype_digit;
use function date;
use function explode;
use function filter_var;
use function in_array;
use function is_string;
use function is_numeric;
use function json_encode;
use function ksort;
use function parse_str;
use function parse_url;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function ucfirst;
use function usort;
use function is_int;
use function is_bool;

/**
 * Import a .eln file.
 */
class Eln extends AbstractZip
{
    protected const string TAGS_SEPARATOR = ',';

    // userid 0 never exists
    protected const int UNKNOWN_USERID = 0;

    // used when the .eln holds no usable permissions and none were passed to the constructor
    private const BasePermissions DEFAULT_TEAM_BASE = BasePermissions::Team;

    private const BasePermissions DEFAULT_USER_BASE = BasePermissions::User;

    // from this internal ELN version, reference extra fields point to nodes of the crate instead of database ids
    private const int METADATA_REFERENCES_ELN_VERSION = 109;

    // archive directory containing ro-crate-metadata.json
    private string $root;

    // complete graph: all nodes from metadata json
    private array $graph;

    private array $linksToCreate = array();

    /** @var array<string, array{entity_type: EntityType, id: int, users: Users, field: string, type: ExtraFieldReference, targets: array<int, string>, is_multiple: bool}> keyed by entity and field, to gather the values of a multi-value field */
    private array $metadataReferencesToResolve = array();

    private array $insertedEntities = array();

    /**
     * Datasets that are the target of an experiments/items extra field, with the type the field expects.
     * A forced entity type must not apply to them, or the reference would point to the wrong kind of entry.
     * @var array<string, EntityType|null>
     */
    private array $metadataTargetTypes = array();

    private array $insertedCompounds = array();

    private array $crateNodeHasPart = array();

    private AbstractEntity $Entity;

    private int $count;

    private int $internalElnVersion = -1;

    // RO-Crate IDs are mapped to freshly created groups for the current entity only.
    private array $groupIds = array();

    private array $groupMembers = array();

    private array $importedUploads = array();

    /** @var list<array{changelog: Changelog, changes: array}> */
    private array $changelogsToRestore = array();

    public function __construct(
        protected Users $requester,
        protected Users $targetUser,
        protected UploadedFile $UploadedFile,
        protected FilesystemOperator $fs,
        protected LoggerInterface $logger,
        protected Compounds $Compounds,
        protected ?EntityType $entityType = null,
        protected ?int $category = null,
        // passing a base replaces the permissions found in the .eln
        protected ?BasePermissions $canreadBase = null,
        protected ?BasePermissions $canwriteBase = null,
        protected string $canread = AbstractEntity::EMPTY_CAN_JSON,
        protected string $canwrite = AbstractEntity::EMPTY_CAN_JSON,
        // only used when the permissions are replaced, and only by the entries that can be booked
        protected ?BasePermissions $canbookBase = null,
        protected string $canbook = AbstractEntity::EMPTY_CAN_JSON,
        private bool $verifyChecksum = true,
        private bool $checksumErrorSkip = false,
    ) {
        parent::__construct(
            $requester,
            $UploadedFile,
            $fs,
            $logger,
        );
        // we might have been forced to cast to int a null value, so bring it back to null
        if ($this->category === 0) {
            $this->category = null;
        }
    }

    #[Override]
    public function getCount(): int
    {
        return $this->count;
    }

    #[Override]
    public function getTargetUserid(): int
    {
        return $this->targetUser->getUserid();
    }

    #[Override]
    public function import(): int
    {
        try {
            $this->prepare();
            return $this->importDatasets();
        } finally {
            $this->cleanup();
        }
    }

    protected function getEntityType(array $dataset): EntityType
    {
        // if it is present in the object, it means we force the entityType
        if ($this->entityType !== null) {
            $referencedType = $this->metadataTargetTypes[$dataset['@id'] ?? ''] ?? null;
            if ($referencedType !== null && $referencedType !== $this->entityType) {
                $this->logger->notice(sprintf(
                    'Keeping %s as %s: it is referenced by an extra field of that type.',
                    $dataset['@id'],
                    $referencedType->value,
                ));
                return $referencedType;
            }
            return $this->entityType;
        }
        // otherwise try looking into "genre" attribute
        if (!empty($dataset['genre'])) {
            return match ($dataset['genre']) {
                'experiment', 'experiments' => EntityType::Experiments,
                'experiment template', 'protocol', 'protocols', 'template' => EntityType::Templates,
                'resource template' => EntityType::ItemsTypes,
                // everything else is a Resource
                default => EntityType::Items,
            };
        }
        // not sure if best to throw an Exception here or have a default
        $this->logger->notice('Could not find entity type (genre), falling back to Resource');
        return EntityType::Items;

    }

    #[Override]
    protected function readArchiveMetadata(ZipArchive $archive): void
    {
        $metadataFile = 'ro-crate-metadata.json';
        $metadataIndex = null;
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index, ZipArchive::FL_UNCHANGED);
            if ($name === false) {
                continue;
            }
            $path = str_replace('//', '/', $name);
            $parts = explode('/', $path);
            if (count($parts) === 2 && $parts[1] === $metadataFile) {
                if ($metadataIndex !== null) {
                    throw new ImproperActionException('The ELN archive contains more than one metadata file.');
                }
                $metadataIndex = $index;
                $this->root = $parts[0];
            }
        }
        if ($metadataIndex === null) {
            throw new ImproperActionException(sprintf(_('Error: could not read archive file properly! (missing %s)'), $metadataFile));
        }
        $input = $archive->getStreamIndex($metadataIndex, ZipArchive::FL_UNCHANGED);
        if ($input === false) {
            throw new ImproperActionException('Could not read the ELN metadata.');
        }
        $limited = new LimitedReadStream(
            $input,
            $this->enforceLimits ? min($this->limits->maxMetadataBytes, $this->limits->maxMemberBytes, $this->limits->maxTotalBytes) : null,
        );
        try {
            $json = json_decode($limited->getContents(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ImproperActionException($e->getMessage());
        } finally {
            $limited->close();
        }
        if (!is_array($json) || !isset($json['@graph']) || !is_array($json['@graph']) || !array_is_list($json['@graph'])) {
            throw new ImproperActionException('The ELN metadata must contain an @graph array.');
        }
        foreach ($json['@graph'] as $node) {
            if (!is_array($node) || !isset($node['@id']) || !is_string($node['@id'])) {
                throw new ImproperActionException('The ELN metadata contains an invalid graph node.');
            }
        }
        $this->graph = $json['@graph'];
        $this->count = $this->preProcess();
    }

    protected function getNodeFromId(string $id): array
    {
        $result = array_find(
            $this->graph,
            function (array $node) use ($id) {
                return $node['@id'] === $id;
            }
        );
        // looking up a node by id should always return something, otherwise there is something seriously wrong
        if ($result === null) {
            $this->logger->error(sprintf('Error looking up the node id %s', $id));
            return array();
        }
        return $result;
    }

    protected function getAuthor(array $dataset): Users
    {
        return $this->targetUser;
    }

    protected function getChangelogAuthor(array $action): Users
    {
        return $this->requester;
    }

    /**
     * Use the existing user with the email of the Person node. Users are not created here (TrustedEln does it).
     * An unknown user gets an id that cannot exist: the field shows "Nothing to show with this id"
     * instead of pointing to an unrelated user of this instance.
     */
    protected function getMetadataUserReference(string $personId): ?int
    {
        $email = $personId === '' ? '' : ($this->getNodeFromId($personId)['email'] ?? '');
        try {
            return ExistingUser::fromEmail((string) $email)->getUserid();
        } catch (ResourceNotFoundException) {
            $this->logger->warning(sprintf('User %s not found on this instance.', $personId === '' ? '(not exported)' : $personId));
            return self::UNKNOWN_USERID;
        }
    }

    /**
     * Only a team the importer can pick in the permissions of an entry: teams are not created here (TrustedEln does it)
     */
    protected function getTeamId(string $name): ?int
    {
        return $this->findIdByName($this->Teams->readAllVisible(), $name);
    }

    /**
     * Only a group the importer can pick in the permissions of an entry: groups are not created here (TrustedEln does it)
     */
    protected function getTeamgroupId(int $teamId, string $name): ?int
    {
        return $this->findTeamgroupId(new TeamGroups($this->requester)->readAllEverything(), $teamId, $name);
    }

    /**
     * The imported entry is a copy owned by the importer: its permissions are never immutable (TrustedEln keeps them).
     * A template keeps the lockdown of the permissions of its derived entries: its new owner can change it.
     */
    protected function isPermissionImmutable(array $permission): bool
    {
        return $this->Entity instanceof AbstractTemplateEntity && ($permission['is_immutable'] ?? false) === true;
    }

    protected function findIdByName(array $rows, string $name): ?int
    {
        $row = array_find($rows, fn(array $row): bool => $row['name'] === $name);
        return $row === null ? null : (int) $row['id'];
    }

    /**
     * The groups are given by the caller: the importer can only pick the ones they see, the CLI finds any (TrustedEln)
     */
    protected function findTeamgroupId(array $teamgroups, int $teamId, string $name): ?int
    {
        $teamgroup = array_find($teamgroups, fn(array $teamgroup): bool => (int) $teamgroup['team'] === $teamId && $teamgroup['name'] === $name);
        return $teamgroup === null ? null : (int) $teamgroup['id'];
    }

    private function importDatasets(): int
    {
        // loop over each hasPart of the root node
        // this is the main import loop
        $current = 1;
        foreach ($this->crateNodeHasPart as $part) {
            $this->logger->debug(sprintf('Processing Dataset %d/%d', $current, $this->count));
            $this->importRootDataset($this->getNodeFromId($part['@id']));
            $current++;
        }

        // All imported entities now have their target IDs
        $this->resolveMetadataReferences();

        $linkReplacements = $this->getChangelogLinkReplacements();

        // Rewrite each body once, before restoring its original history.
        foreach ($this->insertedEntities as $inserted) {
            $entity = $inserted['entity_type']->toInstance(
                $this->Entity->Users,
                $inserted['id'],
                true,
                true,
            );

            $oldBody = $entity->entityData['body'] ?? '';
            $body = strtr($oldBody, $linkReplacements);

            if ($body !== $oldBody) {
                $entity->update(new EntityParams('body', $body));
            }
        }
        // Restore state (archived, deleted, locked) before the changelog, so the changes it creates are replaced
        $this->restoreEntityStates();
        // Restore the original changelog before creating links
        foreach ($this->changelogsToRestore as $pending) {
            $changes = $pending['changes'];

            foreach ($changes as $index => $change) {
                if (in_array($change['target'], array('links', 'created', 'body', 'bodyappend'), true)) {
                    $changes[$index]['content'] = strtr($change['content'], $linkReplacements);
                }
            }
            $pending['changelog']->replaceAll($changes);
        }
        // NOW CREATE THE LINKS
        // TODO avoid having 2 foreach loops...
        $result = array();
        foreach ($this->linksToCreate as $link) {
            foreach ($this->insertedEntities as $entity) {
                if ($link['link_@id'] === $entity['item_@id']) {
                    $result[] = array(
                        'origin_entity_type' => $link['origin_entity_type'],
                        'origin_id' => $link['origin_id'],
                        'link_id' => $entity['id'],
                        'link_entity_type' => $entity['entity_type'],
                    );
                    break;
                }
            }
        }

        foreach ($result as $linkToCreate) {
            $entity = $linkToCreate['origin_entity_type']->toInstance($this->Entity->Users, $linkToCreate['origin_id'], true, true);
            if ($linkToCreate['link_entity_type'] === EntityType::Experiments) {
                $entity->ExperimentsLinks->setId($linkToCreate['link_id']);
                $entity->ExperimentsLinks->createForImport();
            } else {
                $entity->ItemsLinks->setId($linkToCreate['link_id']);
                $entity->ItemsLinks->createForImport();
            }
        }

        return $this->getInserted();
    }

    /**
     * Extra fields of type experiments/items/users/compounds hold database ids, which are meaningless here.
     * The exported PropertyValue references the target node instead: keep it to resolve once everything is imported.
     */
    private function queueMetadataReference(array $node): void
    {
        $type = $this->getMetadataReferenceType($node);
        $value = $node['value'] ?? null;
        if ($type === null || empty($value)) {
            return;
        }
        $field = (string) $node['propertyID'];
        $isMultiple = is_array($value) && array_is_list($value);
        $offset = 0;
        // a multi-value field is exported as one PropertyValue per value: "<field>.<index>" as propertyID, and the field as name
        $name = $node['name'] ?? null;
        if (is_string($name) && str_starts_with($field, $name . '.') && ctype_digit(substr($field, strlen($name) + 1))) {
            $offset = (int) substr($field, strlen($name) + 1);
            $field = $name;
            $value = array($value);
            $isMultiple = true;
        }
        // keep the original position of each value: value_labels are matched to values by index
        $targetAtIds = array();
        foreach (is_array($value) && array_is_list($value) ? $value : array($value) as $index => $reference) {
            $atId = is_array($reference) ? ($reference['@id'] ?? null) : null;
            if (is_string($atId)) {
                $targetAtIds[$offset + $index] = $atId;
            } elseif ($type === ExtraFieldReference::Users) {
                // the user was not exported as a Person node: keep the value, as an unknown user
                $targetAtIds[$offset + $index] = '';
            }
        }
        // the values of a multi-value field come from several PropertyValue nodes: gather them
        $key = sprintf('%s:%d:%s', $this->Entity->entityType->value, (int) $this->Entity->id, $field);
        if (isset($this->metadataReferencesToResolve[$key])) {
            $this->metadataReferencesToResolve[$key]['targets'] += $targetAtIds;
            return;
        }
        $this->metadataReferencesToResolve[$key] = array(
            'entity_type' => $this->Entity->entityType,
            'id' => (int) $this->Entity->id,
            'users' => $this->Entity->Users,
            'field' => $field,
            'type' => $type,
            'targets' => $targetAtIds,
            'is_multiple' => $isMultiple,
        );
    }

    /**
     * The type of the extra field: in additionalType, or in valueReference for archives made before it moved there
     */
    private function getMetadataReferenceType(array $node): ?ExtraFieldReference
    {
        return ExtraFieldReference::tryFrom((string) ($node['additionalType'] ?? $node['valueReference'] ?? ''));
    }

    private function resolveMetadataReferences(): void
    {
        $insertedIds = array_column($this->insertedEntities, 'id', 'item_@id');
        $insertedTypes = array_column($this->insertedEntities, 'entity_type', 'item_@id');
        foreach ($this->metadataReferencesToResolve as $ref) {
            // the nodes of a multi-value field can come in any order
            ksort($ref['targets']);
            $targetIds = array();
            foreach ($ref['targets'] as $index => $targetAtId) {
                $targetId = match ($ref['type']) {
                    ExtraFieldReference::Users => $this->getMetadataUserReference($targetAtId),
                    ExtraFieldReference::Compounds => $this->getOrCreateCompound($targetAtId),
                    // the id is only meaningful if the target was imported as the type the field expects
                    ExtraFieldReference::Experiments => ($insertedTypes[$targetAtId] ?? null) === EntityType::Experiments ? $insertedIds[$targetAtId] : null,
                    ExtraFieldReference::Items => ($insertedTypes[$targetAtId] ?? null) === EntityType::Items ? $insertedIds[$targetAtId] : null,
                };
                if ($targetId === null) {
                    $this->logger->warning(sprintf('Could not resolve metadata reference %s in field %s.', $targetAtId, $ref['field']));
                    continue;
                }
                $targetIds[$index] = $targetId;
            }
            $entity = $ref['entity_type']->toInstance($ref['users'], $ref['id'], true, true);
            // the PropertyValue can name a field that is absent from the imported metadata (edited crate, other software)
            if (!array_key_exists($ref['field'], new Metadata($entity->entityData['metadata'] ?? null)->getExtraFields())) {
                $this->logger->warning(sprintf('Ignoring metadata reference for unknown field %s.', $ref['field']));
                continue;
            }
            if ($targetIds === array()) {
                // nothing could be resolved: do not keep ids pointing to unrelated entries of this instance
                $fieldValue = array('value' => $ref['is_multiple'] ? array() : '', 'value_labels' => null);
            } else {
                $values = array_values($targetIds);
                // update values and labels together, so a label never ends up on another value
                $fieldValue = array(
                    'value' => $ref['is_multiple'] ? $values : $values[0],
                    'value_labels' => $this->getResolvedValueLabels($entity, $ref['field'], $targetIds),
                );
            }
            // a value the field refuses (e.g. a link to the entry itself) must not abort an import where all entries already exist
            try {
                $entity->patch(Action::UpdateMetadataField, array($ref['field'] => $fieldValue));
            } catch (ImproperActionException $e) {
                $this->logger->warning(sprintf('Could not update metadata field %s: %s', $ref['field'], $e->getMessage()));
                // the field still holds the source ids, which point to unrelated entries of this instance
                $entity->patch(Action::UpdateMetadataField, array(
                    $ref['field'] => array('value' => $ref['is_multiple'] ? array() : '', 'value_labels' => null),
                ));
            }
        }
    }

    // older archives hold database ids in reference extra fields: they are kept as they are
    private function hasMetadataReferences(): bool
    {
        return $this->internalElnVersion >= self::METADATA_REFERENCES_ELN_VERSION;
    }

    /**
     * Keep only the labels of the values that could be resolved, in the same order
     */
    private function getResolvedValueLabels(AbstractEntity $entity, string $field, array $resolvedTargets): ?array
    {
        $extraField = new Metadata($entity->entityData['metadata'] ?? null)->getExtraFields()[$field] ?? array();
        $labels = $extraField['value_labels'] ?? null;
        if (!is_array($labels) || !array_is_list($labels)) {
            return null;
        }
        $labels = array_values(array_intersect_key($labels, $resolvedTargets));
        if ($labels === array() || array_filter($labels, is_string(...)) !== $labels) {
            return null;
        }
        return $labels;
    }

    /**
     * Find the datasets referenced by experiments/items extra fields, and the type each field expects
     */
    private function collectMetadataTargetTypes(): void
    {
        foreach ($this->graph as $node) {
            if (($node['@type'] ?? null) !== 'PropertyValue') {
                continue;
            }
            $entityType = match ($this->getMetadataReferenceType($node)) {
                ExtraFieldReference::Experiments => EntityType::Experiments,
                ExtraFieldReference::Items => EntityType::Items,
                default => null,
            };
            $value = $node['value'] ?? null;
            if ($entityType === null || !is_array($value)) {
                continue;
            }
            foreach (array_is_list($value) ? $value : array($value) as $reference) {
                $atId = is_array($reference) ? ($reference['@id'] ?? null) : null;
                if (!is_string($atId)) {
                    continue;
                }
                // referenced with two different types: no type can satisfy both, so let the forced one apply
                $known = array_key_exists($atId, $this->metadataTargetTypes);
                $this->metadataTargetTypes[$atId] = $known && $this->metadataTargetTypes[$atId] !== $entityType ? null : $entityType;
            }
        }
    }

    // Use the MolecularEntity node of the crate: the compound id is only valid on the source instance
    private function getOrCreateCompound(string $id): ?int
    {
        if (isset($this->insertedCompounds[$id])) {
            return $this->insertedCompounds[$id];
        }

        $node = $this->getNodeFromId($id);
        if (($node['@type'] ?? null) !== 'MolecularEntity') {
            return null;
        }
        try {
            // the values come from the archive, not from PubChem, even with a PubChem CID: they get the restricted defaults
            $compoundId = $this->Compounds->createFromCompound($this->compoundFromJsonLd($node), fromPubChem: false);
        } catch (CompoundNotAccessibleException $e) {
            // the compound exists already and the importer cannot read it: import the entry without the link
            $this->logger->warning($e->getMessage());
            return null;
        }
        $this->insertedCompounds[$id] = $compoundId;
        return $compoundId;
    }

    private function compoundFromJsonLd(array $node): Compound
    {
        $casNumber = null;
        $pubchemCid = null;

        $identifiers = is_array($node['identifier'] ?? null) ? $node['identifier'] : array();
        foreach ($identifiers as $identifier) {
            if (!is_array($identifier)) {
                continue;
            }
            if (($identifier['propertyID'] ?? null) === 'CAS Registry Number') {
                $casNumber = $identifier['value'] ?? null;
            }
            if (($identifier['propertyID'] ?? null) === 'PubChem CID') {
                $value = $identifier['value'] ?? null;
                if (is_numeric($value) && (int) $value > 0) {
                    $pubchemCid = (int) $value;
                }
            }
        }
        [$ghsSignalWord, $ghsStatements] = $this->ghsFromPropertyValues($node);
        $str = static fn(mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;
        return new Compound(
            cas: $str($casNumber),
            cid: $pubchemCid,
            inChI: $str($node['inChI'] ?? null),
            inChIKey: $str($node['inChIKey'] ?? null),
            name: $str($node['name'] ?? null),
            iupacName: $str($node['iupacName'] ?? null),
            smiles: $str($node['smiles'] ?? null),
            molecularFormula: $str($node['molecularFormula'] ?? null),
            molecularWeight: is_numeric($node['molecularWeight'] ?? null) ? (float) $node['molecularWeight'] : null,
            ghsSignalWord: $ghsSignalWord,
            ghsStatements: $ghsStatements,
        );
    }

    /**
     * Only the codes are read: the texts come from the reference list of this instance
     *
     * @return array{0: ?GhsSignalWord, 1: string[]}
     */
    private function ghsFromPropertyValues(array $node): array
    {
        $signalWord = null;
        $codes = array();
        $properties = is_array($node['additionalProperty'] ?? null) ? $node['additionalProperty'] : array();
        foreach ($properties as $property) {
            if (!is_array($property) || !is_string($property['value'] ?? null)) {
                continue;
            }
            match ($property['propertyID'] ?? null) {
                Compound::ELN_GHS_SIGNAL_WORD => $signalWord = GhsSignalWord::tryFrom($property['value']),
                Compound::ELN_GHS_HAZARD_STATEMENT, Compound::ELN_GHS_PRECAUTIONARY_STATEMENT => $codes = array_merge($codes, Compound::extractGhsCodes($property['value'])),
                default => null,
            };
        }
        return array($signalWord, $codes);
    }

    private function getChangelogLinkReplacements(): array
    {
        $replacements = array();
        foreach ($this->insertedEntities as $entity) {
            $dataset = $this->getNodeFromId($entity['item_@id']);
            $url = $dataset['url'] ?? null;
            if (!is_string($url)) {
                continue;
            }
            $source = parse_url($url);
            if (!isset($source['path'], $source['query'])) {
                continue;
            }

            $query = array();
            parse_str($source['query'], $query);
            $sourceId = filter_var($query['id'] ?? null, FILTER_VALIDATE_INT);
            if ($sourceId === false) {
                continue;
            }
            $sourcePage = basename($source['path']);
            $sourceType = match ($sourcePage) {
                'experiments.php' => EntityType::Experiments,
                'database.php' => EntityType::Items,
                'templates.php' => EntityType::Templates,
                'resources-templates.php' => EntityType::ItemsTypes,
                default => null,
            };
            if ($sourceType === null) {
                continue;
            }
            $targetPage = $entity['entity_type']->toPage();
            $targetType = $entity['entity_type']->value;
            $targetId = $entity['id'];

            // Entity links
            $replacements[sprintf('%s?mode=view&amp;id=%d', $sourcePage, $sourceId)] = sprintf('%s?mode=view&amp;id=%d', $targetPage, $targetId);
            // Entity revisions
            $replacements[sprintf('revisions.php?type=%s&amp;item_id=%d', $sourceType->value, $sourceId)] = sprintf('revisions.php?type=%s&amp;item_id=%d', $targetType, $targetId);
            // URL in the body.
            $replacements[sprintf('%s?id=%d&amp;mode=view', $sourcePage, $sourceId)] = sprintf('%s?mode=view&amp;id=%d', $targetPage, $targetId);
        }
        return $replacements;
    }

    private function preProcess(): int
    {
        foreach ($this->graph as $node) {
            // find the node describing the crate
            if ($node['@id'] === './') {
                $this->crateNodeHasPart = $node['hasPart'] ?? array();
                if (array_key_exists('version', $node)) {
                    $this->internalElnVersion = (int) $node['version'];
                }
            }
            // detect old elabftw (<5.0.0-beta2) versions where we need to decode characters
            // only newer versions have the areaServed attribute
            if ($node['@id'] === 'ro-crate-metadata.json' &&
                array_key_exists('sdPublisher', $node)) {
                if (!array_key_exists('@id', $node['sdPublisher'])) {
                    continue;
                }

                $sdPublisher = $this->getNodeFromId($node['sdPublisher']['@id']);
                if (!array_key_exists('areaServed', $sdPublisher)) {
                    $this->logger->debug('Found old eLabFTW signature: HTML entities will be converted');
                    $this->switchToEscapeOutput = true;
                }
            }
        }
        if ($this->hasMetadataReferences()) {
            $this->collectMetadataTargetTypes();
        }
        return count($this->crateNodeHasPart);
    }

    /**
     * Import a node of `@type` Dataset: the main kind of node that corresponds to an entity
     */
    private function importRootDataset(array $dataset): void
    {
        if (($dataset['@type'] ?? null) !== 'Dataset') {
            $this->logger->debug(sprintf('Skipping import of non-dataset %s', $dataset['@id'] ?? ''));
            return;
        }
        $Author = $this->getAuthor($dataset);

        // a .eln can contain mixed types: experiments, resources, or templates.
        $entityType = $this->getEntityType($dataset);

        $this->Entity = $entityType->toInstance($Author, bypassReadPermission: true, bypassWritePermission: true);
        $permissions = $this->getPermissions($dataset);

        // CATEGORY
        // a forced category belongs to the forced entity type: do not apply it to a dataset that kept its own type
        $forcedCategory = $this->entityType === null || $entityType === $this->entityType ? $this->category : null;
        $categoryId = $forcedCategory ?? $this->getCategoryIdFromAbout($entityType, $dataset['about'] ?? null);

        // CREATE ENTITY
        // immutability can only be set on creation: update() refuses it on experiments and resources
        $entityId = $this->Entity->create(
            canreadIsImmutable: $permissions['canread']['is_immutable'],
            canwriteIsImmutable: $permissions['canwrite']['is_immutable'],
        );
        $this->Entity->setId($entityId);
        $this->logger->debug(sprintf('Created %s with id: %d', $this->Entity->entityType->value, $entityId));
        // Groups must exist before steps or files are imported, regardless of JSON property order.
        $this->importGroups($dataset);

        // DATE
        $date = date('Y-m-d');
        if (isset($dataset['temporal'])) {
            $date = (new DateTimeImmutable($dataset['temporal']))->format('Y-m-d');
        }
        $this->Entity->update(new EntityParams('date', $date));

        // keep a reference between the `@id` and the fresh id to resolve links later
        $this->insertedEntities[] = array('item_@id' => $dataset['@id'], 'id' => $this->Entity->id, 'entity_type' => $this->Entity->entityType, 'users' => $this->Entity->Users);
        // fix issue with immutable permissions
        $this->Entity->entityData['canread_is_immutable'] = 0;
        $this->Entity->entityData['canwrite_is_immutable'] = 0;
        // permissions patch must happen before bodyappend that contains a readOne()
        foreach ($permissions as $column => $permission) {
            // e.g. the target permissions of a template imported as an experiment
            if (!array_key_exists($column, $this->Entity->entityData)) {
                continue;
            }
            $this->Entity->update(new EntityParams($column . '_base', $permission['base']));
            $this->Entity->update(new EntityParams($column, $permission['can']));
        }
        // content_type
        $contentType = ($dataset['encodingFormat'] ?? 'text/html') === 'text/markdown' ? BodyContentType::Markdown : BodyContentType::Html;
        $this->Entity->update(new EntityParams('content_type', $contentType->value));
        // here we use "text" or "description" attribute as main text
        $this->Entity->update(new EntityParams('bodyappend', ($dataset['text'] ?? '') . ($dataset['description'] ?? '')));
        // TITLE
        $title = $this->transformIfNecessary($dataset['name'] ?? _('Untitled'));
        $this->Entity->update(new EntityParams('title', $title));

        // now we import all the remaining attributes as text/links in the main text
        // we still have an allowlist of attributes imported, which also allows to switch between the kind of values expected
        $bodyAppend = '';
        foreach ($dataset as $attributeName => $value) {
            switch ($attributeName) {
                // CATEGORY
                case 'about':
                    if ($categoryId !== null) {
                        $this->Entity->update(new EntityParams('category', $categoryId));
                    }
                    break;
                    // COMMENTS
                case 'comment':
                    foreach ($value as $comment) {
                        // for backward compatibility with elabftw's .eln from before 4.9, the "comment" attribute MAY contain all, instead of just being a link with an @id
                        // after 4.9 the "comment" attribute contains only a link to an @type: Comment node
                        if (count($comment) === 1) {
                            // resolve the id to get the full node content
                            $comment = $this->getNodeFromId($comment['@id']);
                        }
                        if ($this->importImmutableComment($comment)) {
                            continue;
                        }
                        $author = $this->getNodeFromId($comment['author']['@id']);
                        $content = sprintf(
                            "Imported comment from %s %s (%s)\n\n%s",
                            $this->transformIfNecessary($author['givenName'] ?? ''),
                            $this->transformIfNecessary($author['familyName'] ?? '') ?: $author['name'] ?? 'Unknown',
                            $comment['dateCreated'],
                            $this->transformIfNecessary($comment['text'] ?? '', true),
                        );
                        new Comments($this->Entity)->postAction(Action::Create, array('comment' => $content));
                    }
                    break;

                case 'citation':
                case 'license':
                    $bodyAppend .= sprintf('<h1>%s</h1><ul><li><a href="%s">%s</a></li></ul>', _(ucfirst($attributeName)), $value['@id'], $value['@id']);
                    break;
                case 'funder':
                    $bodyAppend .= $this->attrToHtml($value, _(ucfirst($attributeName)));
                    break;
                    // LINKS
                case 'mentions':
                    foreach ($value as $mention) {
                        // for backward compatibility with elabftw's .eln from before 4.9, the "mention" attribute MAY contain all, instead of just being a link with an @id
                        // after 4.9 the "mention" attribute contains only a link to an @type: Dataset node
                        // after 5.1 the "mention" will point to a Dataset contained in the .eln
                        if (is_array($mention) && count($mention) === 1) {
                            // store a reference for the link to create. We cannot create it now as link might or might not exist yet.
                            $this->linksToCreate[] = array(
                                'origin_entity_type' => $this->Entity->entityType,
                                'origin_id' => $this->Entity->id,
                                'link_@id' => $mention['@id'],
                            );
                        }
                    }
                    break;

                    // METADATA
                case 'variableMeasured':
                    foreach ($value ?? array() as $propval) {
                        // versions before 103 will not be flattened and hold an array of pv
                        // (in 103 we have an array of id)
                        // INTERNAL_ELN_VERSION < 103
                        if ($this->internalElnVersion < 103) {
                            // crates from other tools have no version but are flattened: resolve a bare {"@id": ...} to its PropertyValue node
                            if (!array_key_exists('propertyID', $propval) && array_key_exists('@id', $propval)) {
                                $propval = $this->getNodeFromId($propval['@id']);
                            }
                            if (array_key_exists('propertyID', $propval) && $propval['propertyID'] === 'elabftw_metadata') {
                                // we look for the special elabftw_metadata property and that's what we import
                                $this->Entity->update(new EntityParams('metadata', $propval['value']));
                                break;
                            }
                        } else {
                            // INTERNAL_ELN_VERSION >= 103
                            $node = $this->getNodeFromId($propval['@id']);
                            if ($node['propertyID'] === 'elabftw_metadata') {
                                $this->Entity->update(new EntityParams('metadata', $node['value']));
                                continue;
                            }
                            if ($this->hasMetadataReferences()) {
                                $this->queueMetadataReference($node);
                            }
                        }
                    }
                    break;

                    // RATING
                case 'aggregateRating':
                    $this->Entity->update(new EntityParams('rating', (string) ($value['ratingValue'] ?? '0')));
                    break;
                    // STATUS
                case 'creativeWorkStatus':
                    $this->Entity->update(new EntityParams('status', (string) $this->getStatusId($entityType, $value)));
                    break;
                    // STEPS
                case 'step':
                    if ($this->internalElnVersion < 104) {
                        foreach ($value as $step) {
                            new Steps($this->Entity)->importFromHowToStepOld($step);
                        }
                    } else {
                        foreach ($value as $id) {
                            $step = $this->getNodeFromId($id['@id']);
                            $body = $this->getNodeFromId($step['itemListElement']['@id'])['text'];
                            new Steps($this->Entity)->importFromHowToStep($step, $body, $this->getImportedGroupId($step, 'steps'));
                        }
                    }
                    break;
                    // TAGS: should normally be a comma separated string, but we allow array for BC
                case 'keywords':
                    $tags = $value;
                    if (is_string($tags)) {
                        $tags = explode(self::TAGS_SEPARATOR, $tags);
                    }
                    $Tags = new Tags($this->Entity);
                    foreach ($tags as $tag) {
                        if (!empty($tag)) {
                            $Tags->create(new TagParam($this->transformIfNecessary($tag)), true);
                        }
                    }
                    break;
                case 'https://www.elabftw.net/ns#reactions':
                    $reactions = $value['@value'] ?? array();
                    if (!is_array($reactions)) {
                        $this->logger->warning('Invalid reaction shape: not an array!');
                        break;
                    }
                    foreach ($reactions as $reaction) {
                        if (!is_array($reaction)) {
                            $this->logger->warning('Invalid reaction shape: not an array!');
                            continue;
                        }
                        new Reactions($this->Entity)->import($reaction);
                    }
                    break;
                case 'compounds_links':
                    foreach ($value as $compoundLink) {
                        $id = $compoundLink['@id'] ?? null;
                        if (!is_string($id)) {
                            continue;
                        }
                        $compoundId = $this->getOrCreateCompound($id);
                        if ($compoundId === null) {
                            $this->logger->warning(sprintf('Could not resolve compound %s during ELN import.', $id));
                            continue;
                        }
                        $CompoundsLinks = LinksFactory::getCompoundsLinks($this->Entity, $compoundId);
                        $CompoundsLinks->postAction(Action::Create, array());
                    }
                    break;
                default:
            }
        }

        // Make sure an explicitly requested import category is applied before
        // custom_id so uniqueness is checked against the final category.
        if ($forcedCategory !== null) {
            $this->Entity->update(new EntityParams('category', $forcedCategory));
        }

        // do the CUSTOM ID after everything (especially after the category)
        if (array_key_exists('alternateName', $dataset)) {
            try {
                $this->Entity->patch(Action::Update, array('custom_id' => (string) $dataset['alternateName']));
                // just log the error, don't try and set another custom_id
            } catch (ImproperActionException) {
                $this->logger->error(
                    sprintf('Could not add custom_id to entity %s:%d as it is already in use', $this->Entity->entityType->value, (int) $this->Entity->id)
                );
            }
        }

        $this->Entity->patch(Action::Update, array('bodyappend' => $bodyAppend));

        // also save the Dataset node as a .json file so we don't lose information with things not imported
        // saved as an archived file, so it doesn't appear in the UI but is still there if needed
        $this->Entity->Uploads->createFromString(
            FileFromString::Json,
            'dataset-node-from-ro-crate.json',
            json_encode($dataset, JSON_THROW_ON_ERROR, 1024),
            State::Archived,
        );

        $this->inserted++;
        // now loop over the parts of this node to find the rest of the files
        // the getNodeFromId might return nothing but that's okay, we just continue to try and find stuff
        foreach ($dataset['hasPart'] ?? array() as $part) {
            $this->importPart($this->getNodeFromId($part['@id']));
        }
        $this->restoreUploadOrdering();
        $this->restoreTimestamp($dataset);
        $this->restoreSignatures($dataset);

        // Prepare the original changelog; restore it once all imported entity IDs are known
        if (!empty($dataset['subjectOf'])) {
            $this->changelogsToRestore[] = array(
                'changelog' => new Changelog($this->Entity),
                'changes' => $this->updateActionsToChangelog($dataset['subjectOf']),
            );
        }
    }

    /**
     * Permissions passed to the constructor replace the ones of the .eln, like before they were exported.
     * Otherwise each column of the .eln that eLabFTW can use is restored, and the others keep the defaults.
     */
    private function getPermissions(array $dataset): array
    {
        $permissions = array(
            'canread' => array('base' => ($this->canreadBase ?? self::DEFAULT_TEAM_BASE)->value, 'can' => $this->canread, 'is_immutable' => false),
            'canwrite' => array('base' => ($this->canwriteBase ?? self::DEFAULT_USER_BASE)->value, 'can' => $this->canwrite, 'is_immutable' => false),
            'canbook' => array('base' => ($this->canbookBase ?? self::DEFAULT_TEAM_BASE)->value, 'can' => $this->canbook, 'is_immutable' => false),
        );
        $exported = $dataset[MakeEln::PERMISSIONS_PROPERTY]['@value'] ?? null;
        if ($this->canreadBase !== null || $this->canwriteBase !== null || !is_array($exported)) {
            return $permissions;
        }
        $activeBases = BasePermissions::getActiveBase(Config::getConfig()->configArr);
        foreach (MakeEln::PERMISSIONS_COLUMNS as $column) {
            $permission = $exported[$column] ?? null;
            // a .eln from another software can hold anything
            if (!is_array($permission) || !is_int($permission['base'] ?? null) || !array_key_exists($permission['base'], $activeBases)) {
                continue;
            }
            $permissions[$column] = array(
                'base' => $permission['base'],
                'can' => $this->getCanJson($permission),
                'is_immutable' => $this->isPermissionImmutable($permission),
            );
        }
        return $permissions;
    }

    /**
     * Teams and groups are exported by name, users as Person nodes: find their id on this instance
     * A reference that cannot be resolved is dropped, never replaced by another user, team or group
     */
    private function getCanJson(array $permission): string
    {
        $can = array('teams' => array(), 'teamgroups' => array(), 'users' => array());
        foreach ($this->getReferences($permission, 'teams') as $team) {
            $can['teams'][] = $this->getReferencedTeamId($team, 'name');
        }
        foreach ($this->getReferences($permission, 'teamgroups') as $teamgroup) {
            $teamId = $this->getReferencedTeamId($teamgroup, 'team_name');
            $name = $teamgroup['name'] ?? null;
            $can['teamgroups'][] = $teamId !== null && is_string($name) ? $this->getTeamgroupId($teamId, $name) : null;
        }
        foreach ($this->getReferences($permission, 'users') as $user) {
            $personId = $user['@id'] ?? null;
            $can['users'][] = is_string($personId) ? $this->getMetadataUserReference($personId) : null;
        }
        // array_filter() drops the unresolved references: null, and UNKNOWN_USERID for users
        return json_encode(array_map(
            fn(array $ids): array => array_values(array_unique(array_filter($ids))),
            $can,
        ), JSON_THROW_ON_ERROR);
    }

    private function getReferences(array $permission, string $key): array
    {
        $references = $permission[$key] ?? null;
        return is_array($references) ? array_filter($references, is_array(...)) : array();
    }

    /**
     * The team of the exported entry is the team the entry is imported in, whatever its name
     */
    private function getReferencedTeamId(array $reference, string $nameKey): ?int
    {
        if (($reference['is_entity_team'] ?? false) === true) {
            return $this->requester->team;
        }
        $name = $reference[$nameKey] ?? null;
        return is_string($name) ? $this->getTeamId($name) : null;
    }

    private function restoreEntityStates(): void
    {
        foreach ($this->insertedEntities as $inserted) {
            $entity = $inserted['entity_type']->toInstance($inserted['users'], $inserted['id'], true, true);
            $dataset = $this->getNodeFromId($inserted['item_@id']);
            $state = State::fromName($dataset['status'] ?? State::Normal->name);
            // we use match(true) to be able to match a State and the Locked pseudo-state in the same match
            match (true) {
                $state === State::Archived => $entity->patch(Action::Archive, array()),
                $state === State::Deleted => $entity->patch(Action::Update, array('state' => $state->value)),
                // Restore locked/unlocked condition.
                ($dataset['conditionsOfAccess'] ?? '') === 'Locked' => $this->restoreLock($entity, $dataset),
                default => null,
            };
        }
    }

    private function restoreLock(AbstractEntity $entity, array $dataset): array
    {
        $result = $entity->patch(Action::Lock, array());
        $lockedAt = null;
        foreach ($dataset['subjectOf'] ?? array() as $action) {
            if (($action['object'] ?? '') !== 'locked'
               || ($action['result'] ?? '') !== 'Locked'
               || !is_string($action['startTime'] ?? null)
            ) {
                continue;
            }
            $startTime = new DateTimeImmutable($action['startTime']);
            if ($lockedAt === null || $startTime > $lockedAt) {
                $lockedAt = $startTime;
            }
        }
        if ($lockedAt !== null) {
            $entity->update(new ContentParams('locked_at', date('Y-m-d H:i:s', $lockedAt->getTimestamp())));
        }
        return $result;
    }

    /**
     * Recreate named groups, including empty groups, before importing their members.
     */
    private function importGroups(array $dataset): void
    {
        $this->groupIds = array('steps' => array(), 'uploads' => array());
        $this->groupMembers = array('steps' => array(), 'uploads' => array());
        $this->importedUploads = array();
        $groups = array();
        foreach ($dataset['hasPart'] ?? array() as $part) {
            $group = $this->getNodeFromId($part['@id']);
            if (!in_array($group['@type'] ?? '', array('HowToSection', 'Collection'), true)) {
                continue;
            }
            // A group belonging to another dataset must not be reused for this entity.
            if (($group['isPartOf']['@id'] ?? $dataset['@id']) !== $dataset['@id']) {
                continue;
            }
            $groups[$group['@id']] = $group;
        }
        $groups = array_values($groups);
        usort($groups, static fn(array $a, array $b): int => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));
        foreach ($groups as $group) {
            $isStepGroup = $group['@type'] === 'HowToSection';
            $kind = $isStepGroup ? 'steps' : 'uploads';
            $Groups = $isStepGroup ? new StepGroups($this->Entity) : new UploadGroups($this->Entity);
            $id = $Groups->postAction(Action::Create, array('title' => $this->transformIfNecessary($group['name'] ?? _('Untitled'))));
            $this->groupIds[$kind][$group['@id']] = $id;
            foreach ($group[$isStepGroup ? 'itemListElement' : 'hasPart'] ?? array() as $member) {
                $this->groupMembers[$kind][$member['@id']] = $id;
            }
        }
    }

    private function getImportedGroupId(array $node, string $kind): ?int
    {
        return $this->groupIds[$kind][$node['isPartOf']['@id'] ?? '']
            ?? $this->groupMembers[$kind][$node['@id']]
            ?? null;
    }

    private function restoreUploadOrdering(): void
    {
        if ($this->groupIds['uploads'] === array() || $this->importedUploads === array()) {
            return;
        }
        $uploads = array_values($this->importedUploads);
        usort($uploads, static fn(array $a, array $b): int => $a['position'] <=> $b['position']);
        $ordering = array();
        foreach ($uploads as $upload) {
            $key = $upload['group_id'] ?? 'default';
            $ordering[$key] ??= array('group_id' => $upload['group_id'], 'upload_ids' => array());
            $ordering[$key]['upload_ids'][] = $upload['id'];
        }
        $this->Entity->Uploads->patch(Action::Update, array('grouped_ordering' => array_values($ordering)));
    }

    // convert export UpdateAction to changelog dataset
    private function updateActionsToChangelog(array $actions): array
    {
        $changelog = array();
        foreach ($actions as $action) {
            if (($action['@type'] ?? '') !== 'UpdateAction') {
                continue;
            }
            $target = is_string($action['object'] ?? null) ? $action['object'] : 'import';
            $content = is_string($action['result'] ?? null) ? $action['result'] : '';
            $Author = $this->getChangelogAuthor($action);

            // These targets are rendered as raw HTML in changelog-table.html. Imported
            // history is untrusted and must pass through the same filter as entity bodies.
            if (in_array($target, array('body', 'links', 'created'), true)) {
                $content = Filter::body($content);
            }
            $changelog[] = array(
                'created_at' => new DateTimeImmutable($action['startTime'])->format('Y-m-d H:i:s'),
                'target' => $target,
                'content' => $content,
                'userid' => $Author->getUserid(),
            );
        }
        return $changelog;
    }

    /**
     * `about` is a single reference in eLabFTW's own exports, but other software can link several nodes there.
     * An entity only has one category, so use the first reference that resolves to a named node.
     */
    private function getCategoryIdFromAbout(EntityType $entityType, mixed $about): ?int
    {
        if (!is_array($about)) {
            return null;
        }
        $references = array_is_list($about) ? $about : array($about);
        foreach ($references as $reference) {
            $id = is_array($reference) ? ($reference['@id'] ?? null) : null;
            if (!is_string($id)) {
                continue;
            }
            $node = $this->getNodeFromId($id);
            if (!is_string($node['name'] ?? null) || $node['name'] === '') {
                continue;
            }
            $color = is_string($node['color'] ?? null) ? $node['color'] : null;
            return $this->getCategoryId($entityType, $node['name'], $color);
        }
        return null;
    }

    private function attrToHtml(array $attr, string $title): string
    {
        $html = sprintf('<h1>%s</h1><ul>', $title);
        foreach ($attr as $elem) {
            if (is_string($elem)) {
                $html .= sprintf('<li><a href="%s">%s</a></li>', $elem, $elem);
                continue;
            }
            $node = $this->getNodeFromId($elem['@id']);
            $html .= sprintf('<li><a href="%s">%s</a></li>', $node['@id'], $node['name']);
        }
        return $html . '</ul>';
    }

    private function importPart(array $part): void
    {
        if (!array_key_exists('@type', $part) || empty($part['@type'])) {
            return;
        }

        switch ($part['@type']) {
            case 'Collection':
                if (!isset($this->groupIds['uploads'][$part['@id']])) {
                    break;
                }
                // Files can be referenced by both the entity and the collection. importFile deduplicates them.
                foreach ($part['hasPart'] ?? array() as $reference) {
                    $file = $this->getNodeFromId($reference['@id']);
                    if (($file['@type'] ?? '') === 'File') {
                        $this->importPart($file);
                    }
                }
                break;
            case 'Dataset':
                $this->Entity->patch(Action::Update, array('bodyappend' => $this->part2html($part)));
                foreach ($part['hasPart'] ?? array() as $subpart) {
                    if (($subpart['@type'] ?? '') === 'File') {
                        $this->importFile($subpart);
                    }
                }
                break;
            case 'File':
                if (str_starts_with($part['@id'], 'http')) {
                    // we don't import remote files
                    return;
                }
                $this->importFile($part);
                break;
            default:
        }
    }

    private function importFile(array $file): void
    {
        $id = (string) $file['@id'];
        try {
            $this->assertArchivePathIsSafe($id);
        } catch (ImproperActionException) {
            $this->logger->error(sprintf('Skipping file with unsafe @id: %s', $id));
            return;
        }
        if (isset($this->importedUploads[$id])) {
            return;
        }
        $filepath = $this->tmpDir . '/' . basename($this->root) . '/' . $id;
        $this->logger->debug(sprintf('Importing file: %s', $filepath));
        // fix for bloxberg attachments containing : character
        $filepath = strtr($filepath, ':', '_');
        // quick patch to fix issue with | in the title, but we will need a proper fix to avoid the need for such patches...
        $filepath = strtr($filepath, '|', '_');
        $filepath = strtr($filepath, '"', '_');

        $hasher = new FileHash($this->tmpFs, $filepath);
        $hash = $hasher->getHash();
        // CHECKSUM
        if ($this->verifyChecksum && $hash !== $file['sha256']) {
            $this->logger->error(sprintf(
                'Error: %s has incorrect sha256 sum. Expected: %s. Actual: %s',
                basename($filepath),
                $file['sha256'],
                $hash ?? '?',
            ));
            if ($this->checksumErrorSkip) {
                $this->logger->error('File was not imported.');
                return;
            }
        }
        // CREATE
        $groupId = $this->getImportedGroupId($file, 'uploads');
        $newUploadId = $this->Entity->Uploads->create(new CreateUploadFromFs(
            $this->tmpFs,
            $file['name'] ?? basename($file['@id']),
            $filepath,
            $this->transformIfNecessary($file['description'] ?? '', true) ?: null,
            immutable: $this->isImmutable($file) ? 1 : 0,
            state: ($file['creativeWorkStatus'] ?? '') === State::Archived->name ? State::Archived : State::Normal,
        ), groupId: $groupId);
        $this->importedUploads[$file['@id']] = array(
            'id' => $newUploadId,
            'group_id' => $groupId,
            'position' => (int) ($file['position'] ?? count($this->importedUploads)),
        );
        // the alternateName holds the previous long_name of the file
        if (!empty($file['alternateName'])) {
            // read the newly created upload so we can get the new long_name to replace the old in the body
            $Uploads = new Uploads($this->Entity, $newUploadId);
            $currentBody = $this->Entity->readOne()['body'];
            // also search for url encoded filename
            $newBody = str_replace(array(rawurlencode($file['alternateName']), $file['alternateName']), $Uploads->uploadData['long_name'], $currentBody);
            $this->Entity->patch(Action::Update, array('body' => $newBody));
        }
    }

    /**
     * Restore the original timestamp information: no new timestamp is requested
     * Invalid information is ignored as a whole, so the entry is never partially restored
     */
    private function restoreTimestamp(array $dataset): void
    {
        // crates from older versions or other software have no timestamp information
        if (!array_key_exists(MakeEln::TIMESTAMP_PROPERTY, $dataset)) {
            return;
        }
        $value = $dataset[MakeEln::TIMESTAMP_PROPERTY]['@value'] ?? null;
        $timestamp = is_array($value) ? $value : array();
        $timestampedAt = $this->getImportedDate($timestamp['timestamped_at'] ?? null);
        // only look for the user once the rest is valid: the CLI would create them
        $timestampedBy = $timestampedAt === null ? null : $this->getImportedUserid($timestamp['timestamped_by'] ?? null);
        if ($timestampedBy === null) {
            $this->logger->warning(sprintf('Ignoring invalid timestamp information of %s during ELN import.', $dataset['@id']));
            return;
        }
        $sql = sprintf(
            'UPDATE %s SET timestamped = 1, timestampedby = :userid, timestamped_at = :timestamped_at WHERE id = :id',
            $this->Entity->entityType->value,
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':userid', $timestampedBy, PDO::PARAM_INT);
        $req->bindValue(':timestamped_at', $timestampedAt);
        $req->bindValue(':id', $this->Entity->id, PDO::PARAM_INT);
        $this->Db->execute($req);
    }

    /**
     * Restore the original signature information: nothing is signed again
     * Invalid information is ignored as a whole, so the entry is never partially restored
     */
    private function restoreSignatures(array $dataset): void
    {
        // crates from older versions or other software have no signature information
        if (!array_key_exists(MakeEln::SIGNATURE_PROPERTY, $dataset)) {
            return;
        }
        $value = $dataset[MakeEln::SIGNATURE_PROPERTY]['@value'] ?? null;
        $signature = is_array($value) ? $value : array();
        $count = $signature['signature_count'] ?? null;
        $lastSignedAt = $this->getImportedDate($signature['last_signed_at'] ?? null);
        // only look for the user once the rest is valid: the CLI would create them
        $lastSignedBy = is_int($count) && $count > 0 && $lastSignedAt !== null
            ? $this->getImportedUserid($signature['last_signed_by'] ?? null)
            : null;
        if ($lastSignedBy === null) {
            $this->logger->warning(sprintf('Ignoring invalid signature information of %s during ELN import.', $dataset['@id']));
            return;
        }
        $sql = sprintf(
            'UPDATE %s SET signature_count = :count, last_signed_at = :last_signed_at, last_signed_by = :userid WHERE id = :id',
            $this->Entity->entityType->value,
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':count', $count, PDO::PARAM_INT);
        $req->bindValue(':last_signed_at', $lastSignedAt);
        $req->bindValue(':userid', $lastSignedBy, PDO::PARAM_INT);
        $req->bindValue(':id', $this->Entity->id, PDO::PARAM_INT);
        $this->Db->execute($req);
    }

    /**
     * A signature comment keeps its original text, author and date, and stays immutable
     * Without a valid text, author or date, it is imported like any other comment
     */
    private function importImmutableComment(array $comment): bool
    {
        if (!$this->isImmutable($comment)) {
            return false;
        }
        $text = $comment['text'] ?? null;
        $createdAt = $this->getImportedDate($comment['dateCreated'] ?? null);
        if (is_string($text) && $text !== '' && $createdAt !== null) {
            $userid = $this->getImportedUserid($comment['author'] ?? null);
            if ($userid !== null) {
                new ImmutableComments($this->Entity)->createForImport(new CommentParam($this->transformIfNecessary($text, true)), $userid, $createdAt);
                return true;
            }
        }
        $this->logger->warning(sprintf('Invalid immutable comment %s: imported as a regular comment.', $comment['@id'] ?? ''));
        return false;
    }

    /**
     * Only an explicit true makes a file or a comment immutable: never its name or its content
     */
    private function isImmutable(array $node): bool
    {
        $isImmutable = $node[MakeEln::IS_IMMUTABLE_PROPERTY] ?? false;
        if (!is_bool($isImmutable)) {
            $this->logger->warning(sprintf('Ignoring invalid immutability of %s during ELN import.', $node['@id'] ?? ''));
            return false;
        }
        return $isImmutable;
    }

    /**
     * An exported ATOM date, converted for the database, or null if it is not valid
     */
    private function getImportedDate(mixed $date): ?string
    {
        if (!is_string($date)) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $date);
        // getLastErrors() also reports the overflows that createFromFormat() silently accepts, like a 13th month
        if ($parsed === false || DateTimeImmutable::getLastErrors() !== false) {
            return null;
        }
        // the range of a TIMESTAMP column: a date outside it would make the query fail
        if ($parsed->getTimestamp() < 1 || $parsed->getTimestamp() > 2147483647) {
            return null;
        }
        return date('Y-m-d H:i:s', $parsed->getTimestamp());
    }

    /**
     * The user of this instance for a Person node, with the same rules as the users of extra fields and permissions:
     * an existing user from the web interface, an existing or created user from the CLI (TrustedEln)
     */
    private function getImportedUserid(mixed $person): ?int
    {
        $personId = is_array($person) ? ($person['@id'] ?? null) : null;
        if (!is_string($personId) || $personId === '') {
            return null;
        }
        $userid = $this->getMetadataUserReference($personId);
        return $userid === null || $userid === self::UNKNOWN_USERID ? null : $userid;
    }

    private function part2html(array $part): string
    {
        $html = sprintf('<p>%s<br>%s', $part['name'] ?? '', $part['dateCreated'] ?? '');
        $html .= '<ul>';
        foreach ($part['hasPart'] ?? array() as $subpart) {
            $html .= sprintf(
                '<li>%s %s</li>',
                basename($subpart['@id']),
                $this->transformIfNecessary($subpart['description'] ?? ''),
            );
        }
        $html .= '</ul>';
        return $html;
    }
}
