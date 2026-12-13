<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\AuditEvent;

use Elabftw\Enums\AuditCategory;
use Override;

use function array_merge;
use function json_encode;
use function sprintf;

/**
 * A user explicitly accepted the terms of service during login.
 * The audit log entry creation time is the acceptance timestamp.
 */
final class TosAccepted extends AbstractAuditEvent
{
    public function __construct(int $userid, private string $tosHash)
    {
        parent::__construct($userid, $userid);
    }

    #[Override]
    public function getBody(): string
    {
        return sprintf('Terms of service accepted (sha256: %s)', $this->tosHash);
    }

    #[Override]
    public function getJsonBody(): string
    {
        return json_encode(
            array_merge($this->getBaseInfo(), array('tos_sha256' => $this->tosHash)),
            JSON_THROW_ON_ERROR,
        );
    }

    #[Override]
    public function getCategory(): AuditCategory
    {
        return AuditCategory::TosAccepted;
    }
}
