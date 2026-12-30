<?php

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Interfaces;

use Elabftw\Models\OntologyProviders;
use Elabftw\Services\Ols4Client;

/**
 * A read request that is sent to the configured ontology providers
 * The controller queries each provider in turn, see OntologyLookupController
 */
interface OntologyLookupInterface
{
    // the providers to query: all of them, or the one requested
    public function getProviders(): OntologyProviders;

    // the request made to one provider
    public function fetch(Ols4Client $client): array;

    // key identifying a row of a list result, or null when a single record is looked up
    public function getResultKey(): ?string;

    // maximum number of rows of a list result, 0 for no limit
    public function getResultLimit(): int;
}
