<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use DateTimeImmutable;
use Elabftw\Elabftw\PermissionsHelper;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Orderby;
use Elabftw\Models\Experiments;
use Elabftw\Models\FavTags;
use Elabftw\Models\Items;
use Elabftw\Models\ItemsTypes;
use Elabftw\Models\Scheduler;
use Elabftw\Models\TagFolders;
use Elabftw\Models\Templates;
use Elabftw\Models\UserRequestActions;
use Elabftw\Params\DisplayParams;
use Override;

use function array_column;
use function array_merge;
use function array_slice;
use function count;
use function max;
use function _;

/**
 * For dashboard.php
 */
final class DashboardController extends AbstractHtmlController
{
    private const int SHOWN_NUMBER = 6;

    private const int FOLDER_PAGE_SIZE = 50;

    #[Override]
    protected function getTemplate(): string
    {
        return $this->app->Request->query->has('folder') ? 'folders.html' : 'dashboard.html';
    }

    #[Override]
    protected function getPageTitle(): string
    {
        return $this->app->Request->query->has('folder') ? _('Folders') : _('Dashboard');
    }

    #[Override]
    protected function getData(): array
    {
        $query = $this->app->Request->query;
        if ($query->has('folder')) {
            $folders = new TagFolders($this->app->Users);
            $id = $query->getInt('folder');
            $offset = max(0, $query->getInt('offset'));
            $shared = $query->get('tree') === 'shared';
            $trees = $folders->trees($id, $shared);
            $entries = $id === 0 ? array() : $folders->entries($id, self::FOLDER_PAGE_SIZE + 1, $offset, $shared);
            return array_merge(parent::getData(), array(
                'entityTypes' => array_column(EntityType::cases(), null, 'value'),
                'folderId' => $id,
                'folderTrees' => $trees,
                'activeTree' => $shared ? 'shared' : 'personal',
                'entries' => array_slice($entries, 0, self::FOLDER_PAGE_SIZE),
                'offset' => $offset,
                'pageSize' => self::FOLDER_PAGE_SIZE,
                'hasNext' => count($entries) > self::FOLDER_PAGE_SIZE,
            ));
        }

        $DisplayParamsExp = new DisplayParams(
            $this->app->Users,
            EntityType::Experiments,
            orderby: Orderby::Lastchange,
            limit: self::SHOWN_NUMBER,
        );
        $Experiments = new Experiments($this->app->Users);
        $Items = new Items($this->app->Users);
        $ItemsTypes = new ItemsTypes($this->app->Users);
        $Templates = new Templates($this->app->Users);
        $now = new DateTimeImmutable();
        $Scheduler = new Scheduler($Items, start: $now->format(DateTimeImmutable::ATOM));
        // for items we need to create a new DisplayParams object, otherwise the scope setting will also apply here
        $DisplayParamsItems = new DisplayParams(
            $this->app->Users,
            EntityType::Items,
            orderby: Orderby::Lastchange,
            limit: self::SHOWN_NUMBER,
        );
        $PermissionsHelper = new PermissionsHelper();
        $UserRequestActions = new UserRequestActions($this->app->Users);

        $DisplayParamsTemplates = new DisplayParams($this->app->Users, EntityType::Templates);
        $DisplayParamsItemsTypes = new DisplayParams($this->app->Users, EntityType::ItemsTypes);

        $FavTags = new FavTags($this->app->Users);
        $favTagsArr = $FavTags->readAll();

        return array_merge(
            parent::getData(),
            array(
                'folderTrees' => $this->app->isAnonymous() ? null : new TagFolders($this->app->Users)->trees(),
                'bookingsArr' => $Scheduler->readAll(maskPending: false),
                'itemsStatusArr' => $this->app->itemsStatusArr,
                'experimentsArr' => $Experiments->readLatestForDashboard($DisplayParamsExp),
                'experimentsStatusArr' => $this->app->experimentsStatusArr,
                'favTagsArr' => $favTagsArr,
                'itemsArr' => $Items->readLatestForDashboard($DisplayParamsItems),
                'itemsTemplatesArr' => $ItemsTypes->readAllSimple($DisplayParamsItemsTypes),
                'requestActionsArr' => $UserRequestActions->readAllFull(),
                'templatesArr' => $Templates->readAllSimple($DisplayParamsTemplates),
                'usersArr' => $this->app->Users->readAllActiveFromTeam(),
                'visibilityArr' => $PermissionsHelper->getAssociativeArray(),
            ),
        );
    }
}
