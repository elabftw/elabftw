<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Elabftw\Elabftw\Authentication;
use Elabftw\Interfaces\LoginStepInterface;

final readonly class MfaRequired implements LoginStepInterface
{
    public function __construct(
        public Authentication $authentication,
        // only a security key is accepted as second factor
        public bool $webAuthnRequired = false,
    ) {}
}
