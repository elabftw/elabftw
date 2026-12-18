<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Import;

use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\Usergroup;
use Elabftw\Enums\Users2TeamsTargets;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Make\MakeEln;
use Elabftw\Models\TeamGroups;
use Elabftw\Models\Teams;
use Elabftw\Models\Users2Teams;
use Elabftw\Models\Users\ExistingUser;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Models\Users\Users;
use Elabftw\Models\Users\ValidatedUser;
use Elabftw\Services\UserArchiver;
use Override;

use function sprintf;
use function array_find;
use function array_key_exists;
use function is_array;
use function is_string;

/**
 * Import a trusted .eln file: the Author and the permissions will be respected, and users, teams and groups created
 */
final class TrustedEln extends Eln
{
    public bool $requesterIsAuthor = false;

    // CLI imports are not subject to the web interface's archive limits.
    protected bool $enforceLimits = false;

    #[Override]
    protected function getChangelogAuthor(array $action): Users
    {
        $agent = $action['agent'] ?? null;
        if (!is_array($agent) || !is_string($agent['@id'] ?? null)) {
            throw new ImproperActionException(
                'Cannot restore changelog author: missing or invalid agent.'
            );
        }
        return $this->getOrCreateUser($agent['@id']);
    }

    #[Override]
    protected function getAuthor(array $dataset): Users
    {
        if ($this->requesterIsAuthor) {
            return $this->requester;
        }
        if (!array_key_exists('author', $dataset)) {
            $this->logger->warning('Could not find "author" property in Dataset node! Falling back to requester.');
            return $this->requester;
        }
        if (!is_array($dataset['author']) || !array_key_exists('@id', $dataset['author'])) {
            $this->logger->warning('Invalid "author" property in Dataset node. Falling back to requester.');
            return $this->requester;
        }

        // look for the Author node, and create the user if they do not exist
        $Author = $this->getOrCreateUser($dataset['author']['@id']);
        $Author->team = $this->requester->team;
        $Author->userData['team'] = $this->requester->team;
        return $Author;
    }

    #[Override]
    protected function getMetadataUserReference(string $personId): ?int
    {
        // no Person node was exported for this user: nothing to create
        if ($personId === '') {
            return parent::getMetadataUserReference($personId);
        }
        try {
            return $this->getOrCreateUser($personId)->getUserid();
        } catch (ImproperActionException $e) {
            $this->logger->warning(sprintf('Could not create user %s: %s', $personId, $e->getMessage()));
            return self::UNKNOWN_USERID;
        }
    }

    #[Override]
    protected function getTeamId(string $name): int
    {
        $Teams = new Teams(new UltraAdmin());
        return $this->findIdByName($Teams->selectAll(), $name) ?? $Teams->create($name);
    }

    /**
     * A missing group is created empty: its members are not exported
     */
    #[Override]
    protected function getTeamgroupId(int $teamId, string $name): int
    {
        // TeamGroups creates the group in the team of its user
        $TeamGroups = new TeamGroups(new UltraAdmin(team: $teamId));
        return $this->findTeamgroupId($TeamGroups->readAllEverything(), $teamId, $name) ?? $TeamGroups->create($name);
    }

    #[Override]
    protected function isPermissionImmutable(array $permission): bool
    {
        return ($permission['is_immutable'] ?? false) === true;
    }

    private function getOrCreateUser(string $personId): Users
    {
        $person = $this->getNodeFromId($personId);
        $team = $this->requester->team ?? 0;
        $role = array_find(
            is_array($person['memberOf'] ?? null) ? $person['memberOf'] : array(),
            fn(mixed $role): bool => is_array($role) && ($role[MakeEln::IS_EXPORTED_TEAM_PROPERTY] ?? false) === true,
        );
        $isAdmin = ($role[MakeEln::IS_ADMIN_PROPERTY] ?? false) === true ? BinaryValue::True : BinaryValue::False;
        try {
            $Author = ExistingUser::fromEmail($person['email'] ?? 'undefined');
            // an existing membership in the destination team is never modified
            if ($role === null || !new Users2Teams($this->requester)->create($Author->getUserid(), $team, $isAdmin)) {
                return $Author;
            }
        } catch (ResourceNotFoundException) {
            $Author = ValidatedUser::createFromPerson($person, $team, $isAdmin === BinaryValue::True ? Usergroup::Admin : Usergroup::User);
            $this->logger->info(sprintf('Created user with email: %s', $person['email']));
        }
        // is_owner can only be set by a sysadmin: like archiving, this is done on behalf of the CLI
        $Users2Teams = new Users2Teams(new UltraAdmin(team: $team));
        if (($role[MakeEln::IS_OWNER_PROPERTY] ?? false) === true) {
            $Users2Teams->patchUser2Team(array('target' => Users2TeamsTargets::IsOwner->value, 'team' => $team, 'content' => 1), $Author->getUserid());
        }
        if (($role[MakeEln::IS_RESTRICTED_PROPERTY] ?? false) === true) {
            $Users2Teams->patchUser2Team(array('target' => Users2TeamsTargets::IsRestricted->value, 'team' => $team, 'content' => 1), $Author->getUserid());
        }
        if (($role[MakeEln::IS_ARCHIVED_PROPERTY] ?? false) === true) {
            try {
                // the requester can be a regular user (--userid option), but archiving is done on behalf of the CLI.
                new UserArchiver(new UltraAdmin(team: $team), new Users($Author->getUserid(), $team))
                    ->setArchived(BinaryValue::True);
            } catch (ImproperActionException | UnprocessableContentException $e) {
                $this->logger->warning(sprintf('Could not archive user %s in team %d: %s', $person['email'], $team, $e->getMessage()));
            }
        }
        return $Author;
    }
}
