<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\Scope;
use Elabftw\Traits\TestsUtilsTrait;

use function array_column;

/**
 * Behaviour specific to resources: see EntityTest and ConcreteEntityTest for the rest
 */
class ItemsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Items $Items;

    protected function setUp(): void
    {
        $admin = $this->getRandomUserInTeam(1, admin: 1);
        $this->Items = $this->getFreshItemWithGivenUser($admin);
    }

    public function testReadBookable(): void
    {
        $otherTeamItems = new Items($this->getRandomUserInTeam(2));
        $otherTeamItemId = $otherTeamItems->create(
            title: 'Bookable resource from another team',
            canreadBase: BasePermissions::Organization,
            isBookable: BinaryValue::True,
        );
        $teamItemIds = array_column($this->Items->readBookable(Scope::Team), 'id');
        $everythingItemIds = array_column($this->Items->readBookable(Scope::Everything), 'id');

        $this->assertNotContains($otherTeamItemId, $teamItemIds);
        $this->assertContains($otherTeamItemId, $everythingItemIds);
    }

    public function testCanBookInPast(): void
    {
        // use a normal user
        $Items = new Items($this->getRandomUserInTeam(1));
        $new = $Items->create();
        $Items->setId($new);
        $Items->patch(Action::Update, array('book_users_can_in_past' => '1'));
        $this->assertTrue($Items->canBookInPast());
        $Items->patch(Action::Update, array('book_users_can_in_past' => '0'));
        $this->assertFalse($Items->canBookInPast());
        // now as admin
        $this->Items->setId($new);
        $this->assertTrue($this->Items->canBookInPast());
    }
}
