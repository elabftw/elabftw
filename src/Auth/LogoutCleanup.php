<?php

/**
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Auth;

use Closure;
use Symfony\Component\HttpFoundation\Request;

use function setcookie;
use function time;

/** php-saml and the logout error handler can both request cleanup. */
final class LogoutCleanup
{
    private bool $done = false;

    public function __construct(
        private readonly Closure $audit,
        private readonly Closure $clearLocal,
        private readonly ?Closure $invalidateToken = null,
    ) {}

    public function __invoke(bool $tokenAlreadyRevoked = false): void
    {
        if ($this->done) {
            return;
        }

        try {
            if (!$tokenAlreadyRevoked && $this->invalidateToken !== null) {
                ($this->invalidateToken)();
            }
            ($this->audit)();
        } finally {
            // A failed token update or audit insert must not leave the browser authenticated.
            ($this->clearLocal)();
            $this->done = true;
        }
    }

    public static function clearCookies(Request $request): void
    {
        $options = array('expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax');
        $cookies = array('token', 'token_team', 'saml_token', 'icanhazcookies', 'kickreason');
        if (!$request->query->has('keep_redirect')) {
            $cookies[] = 'elab_redirect';
        }
        foreach ($cookies as $name) {
            setcookie($name, '', $options);
        }
    }
}
