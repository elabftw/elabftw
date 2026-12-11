<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Interfaces;

interface WebAuthnVerifierInterface
{
    /**
     * Verify the response of navigator.credentials (get or create) sent by the browser during login
     */
    public function verify(int $userid, string $response): void;
}
