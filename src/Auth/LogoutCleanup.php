<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Closure;

/** php-saml and the logout error handler can both request cleanup. */
final class LogoutCleanup
{
    private bool $done = false;

    public function __construct(private readonly Closure $persist, private readonly Closure $clearLocal) {}

    public function __invoke(): void
    {
        if ($this->done) {
            return;
        }

        try {
            ($this->persist)();
        } finally {
            // A failed token update or audit insert must not leave the browser authenticated.
            ($this->clearLocal)();
            $this->done = true;
        }
    }
}
