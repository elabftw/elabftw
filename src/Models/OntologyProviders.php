<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\Env;
use Elabftw\Elabftw\OntologyIdentifiers;
use Elabftw\Enums\Action;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\Users\Users;
use Elabftw\Params\Guard;
use Elabftw\Services\Ols4Client;
use Elabftw\Services\OntologyCache;
use Elabftw\Traits\SetIdTrait;
use GuzzleHttp\Client;
use Override;
use PDO;

use function _;
use function array_key_exists;
use function count;
use function sprintf;
use function trim;

/**
 * OLS4-compatible ontology services: defined by Sysadmin, then a Team Admin selects the one used by their team
 */
final class OntologyProviders extends AbstractRest
{
    use SetIdTrait;

    private const int MAX_NAME_LENGTH = 255;

    public function __construct(private Users $requester, ?int $id = null)
    {
        parent::__construct();
        $this->setId($id);
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('api/v2/ontology_providers/%s', $this->id ?? '');
    }

    /**
     * Name and URL of the providers are not secret: every user can see them, and which one their team uses
     */
    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $sql = 'SELECT ontology_providers.id, ontology_providers.name, ontology_providers.base_url,
            ontology_providers.created_at, ontology_providers.modified_at,
            (ontology_providers.id = teams.ontology_provider) AS is_team_provider
            FROM ontology_providers
            LEFT JOIN teams ON (teams.id = :team)
            ORDER BY ontology_providers.name ASC';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':team', $this->requester->getTeam(), PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    #[Override]
    public function readOne(): array
    {
        if ($this->id === null) {
            return $this->readAll();
        }
        $sql = 'SELECT id, name, base_url, created_at, modified_at FROM ontology_providers WHERE id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $this->Db->fetch($req);
    }

    #[Override]
    public function postAction(Action $action, array $reqBody): int
    {
        $this->requester->isSysadminOrExplode();
        return $this->create(
            Guard::getNonEmptyStringValueOfRequiredParam('name', $reqBody),
            Guard::getNonEmptyStringValueOfRequiredParam('base_url', $reqBody),
        );
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $this->requester->isSysadminOrExplode();
        $provider = $this->readOne();
        $id = (int) $provider['id'];
        match ($action) {
            Action::Update => $this->update($params),
            // empty the cache of this provider, for instance after the ontologies were updated on the service
            Action::Replace => new OntologyCache()->clearProvider($id),
            Action::Test => (
                function () use ($id): void {
                    // bypass the cache: we want to know if the service answers now
                    $Cache = new OntologyCache();
                    $Cache->clearProvider($id);
                    if (count($this->getClient()->listOntologies()) === 0) {
                        throw new ImproperActionException(_('The ontology service answered but provided no ontology.'));
                    }
                }
            )(),
            default => throw new ImproperActionException('Incorrect action parameter'),
        };
        return $this->readOne();
    }

    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->requester->isSysadminOrExplode();
        // teams using it go back to no provider (ON DELETE SET NULL) and its cache is removed (ON DELETE CASCADE)
        $req = $this->Db->prepare('DELETE FROM ontology_providers WHERE id = :id');
        $req->bindValue(':id', $this->id, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }

    public function create(string $name, string $baseUrl): int
    {
        $sql = 'INSERT INTO ontology_providers (name, base_url) VALUES (:name, :base_url)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':name', $this->checkName($name));
        $req->bindValue(':base_url', OntologyIdentifiers::baseUrl($baseUrl));
        $this->Db->execute($req);
        return $this->Db->lastInsertId();
    }

    /**
     * The provider selected by the team, or an exception if the team has none
     */
    public static function forTeam(Users $requester): self
    {
        $Providers = new self($requester);
        $req = $Providers->Db->prepare('SELECT ontology_provider FROM teams WHERE id = :team');
        $req->bindValue(':team', $requester->getTeam(), PDO::PARAM_INT);
        $Providers->Db->execute($req);
        $providerId = $req->fetchColumn();
        if ($providerId === false || $providerId === null) {
            throw new ImproperActionException(_('No ontology provider is configured for your team. Ask a team Admin to select one in the Admin panel.'));
        }
        $Providers->setId((int) $providerId);
        return $Providers;
    }

    /**
     * A client to query this provider, through the instance proxy and cache
     */
    public function getClient(): Ols4Client
    {
        $provider = $this->readOne();
        if (!array_key_exists('base_url', $provider)) {
            throw new ResourceNotFoundException();
        }
        $Config = Config::getConfig();
        return new Ols4Client(
            new Client(),
            new OntologyCache(),
            (int) $provider['id'],
            (string) $provider['base_url'],
            $Config->configArr['proxy'],
            !Env::asBool('DEV_MODE'),
        );
    }

    private function update(array $params): bool
    {
        $id = $this->id;
        if (array_key_exists('name', $params)) {
            $req = $this->Db->prepare('UPDATE ontology_providers SET name = :name WHERE id = :id');
            $req->bindValue(':name', $this->checkName((string) $params['name']));
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            $this->Db->execute($req);
        }
        if (array_key_exists('base_url', $params)) {
            $req = $this->Db->prepare('UPDATE ontology_providers SET base_url = :base_url WHERE id = :id');
            $req->bindValue(':base_url', OntologyIdentifiers::baseUrl((string) $params['base_url']));
            $req->bindValue(':id', $id, PDO::PARAM_INT);
            $this->Db->execute($req);
            // cached answers came from the previous service
            new OntologyCache()->clearProvider($id ?? 0);
        }
        return true;
    }

    private function checkName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new ImproperActionException(sprintf('Empty value found for %s', 'name'));
        }
        return Guard::getStringWithMaxLength($name, self::MAX_NAME_LENGTH);
    }
}
