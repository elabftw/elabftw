<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Exceptions;

use Override;

use function _;

/**
 * Throw this if the WebAuthn (security key) verification failed
 */
final class InvalidWebAuthnResponseException extends UnauthorizedException
{
    #[Override]
    protected function getErrorMessage(): string
    {
        return _('The security key could not be verified.');
    }
}
