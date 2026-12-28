<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Interfaces\ControllerInterface;
use Elabftw\Models\Users\Users;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Override;

abstract class AbstractController implements ControllerInterface
{
    public function __construct(protected Users $requester, protected Request $Request) {}

    #[Override]
    abstract public function getResponse(): Response;

    /**
     * Save and close the session before a slow operation, such as a request to an external service.
     * PHP locks the session file until the end of the request, so the other requests of this user would wait for it.
     * The session must not be used after this: reading it would open and lock it again.
     */
    protected function releaseSession(): void
    {
        // there is no session in tests or in commands
        if ($this->Request->hasSession() && $this->Request->getSession()->isStarted()) {
            $this->Request->getSession()->save();
        }
    }
}
