<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Models\Notifications;

use Elabftw\Enums\Notifications;
use Elabftw\Interfaces\MailableInterface;
use Elabftw\Models\Users\Users;
use Override;

use function _;

final class SecurityKeyChanged extends EmailOnlyNotifications implements MailableInterface
{
    protected Notifications $category = Notifications::SecurityKeyChanged;

    public function __construct(Users $targetUser, private bool $added)
    {
        parent::__construct($targetUser);
    }

    #[Override]
    public function getEmail(): array
    {
        return array(
            'subject' => $this->added ? _('Security key registered') : _('Security key removed'),
            'body' => _('Your security keys have changed. If you did not request this change, contact your system administrator immediately.'),
        );
    }

    #[Override]
    protected function getBody(): array
    {
        return array('added' => $this->added);
    }
}
