<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Interfaces\OntologyLookupInterface;
use Elabftw\Models\OntologyProviders;
use Elabftw\Models\Users\Users;
use Override;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_map;

/**
 * Send an ontology lookup to the configured providers
 * A provider that cannot answer is skipped, so another provider can answer instead
 */
final class OntologyLookupController extends AbstractController
{
    public function __construct(Users $requester, Request $Request, private OntologyLookupInterface $Lookup)
    {
        parent::__construct($requester, $Request);
    }

    #[Override]
    public function getResponse(): Response
    {
        return new JsonResponse($this->getResults());
    }

    /**
     * A single record comes from the first provider that has it. Lists of all providers are merged.
     * The error of a failed provider is only reported if no provider answered.
     */
    public function getResults(): array
    {
        $key = $this->Lookup->getResultKey();
        $lists = array();
        $error = null;
        // a slow provider must not block the other requests of this user
        $this->releaseSession();
        foreach ($this->Lookup->getProviders()->getSources() as $provider) {
            try {
                $rows = $this->Lookup->fetch(OntologyProviders::getClientFor($provider));
            } catch (ImproperActionException $e) {
                $error = $e;
                continue;
            }
            $origin = array('provider_id' => (int) $provider['id'], 'provider_name' => $provider['name']);
            if ($key === null) {
                return $rows + $origin;
            }
            $lists[] = array_map(static fn(array $row): array => $row + $origin, $rows);
        }
        if ($lists === array() && $error !== null) {
            throw $error;
        }
        if ($key === null) {
            throw new ResourceNotFoundException();
        }
        return OntologyProviders::mergeResults($lists, $key, $this->Lookup->getResultLimit());
    }
}
