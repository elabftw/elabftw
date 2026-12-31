<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\Elabftw\App;
use Elabftw\Models\Items;
use Elabftw\Models\ItemsTypes;
use Elabftw\Models\ProcurementRequests;
use Override;

use function _;
use function ngettext;

/**
 * For database.php
 */
final class DatabaseController extends AbstractEntityController
{
    public function __construct(App $app, Items|ItemsTypes $entity)
    {
        parent::__construct($app, $entity);

        $this->categoryArr = $app->itemsCategoryArr;
        $this->statusArr = $app->itemsStatusArr;
    }

    #[Override]
    protected function getPageTitle(): string
    {
        if ($this->Entity instanceof Items) {
            return ngettext('Resource', 'Resources', 2);
        }
        return _('Resource templates');
    }

    #[Override]
    protected function getEntityProcurementRequestsArr(): array
    {
        // procurement requests are internal team data, never show them to anonymous visitors
        if (!$this->Entity instanceof Items || $this->App->isAnonymous()) {
            return array();
        }
        return new ProcurementRequests($this->App->Teams)->readActiveForEntity($this->Entity->id ?? 0);
    }

    #[Override]
    protected function getUpcomingBookingsArr(): array
    {
        if (!$this->Entity instanceof Items || !$this->Entity->entityData['is_bookable']) {
            return array();
        }
        return $this->Entity->readUpcomingBookings();
    }
}
