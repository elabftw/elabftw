<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Enums\Action;
use Elabftw\Enums\BasePermissions;
use Elabftw\Enums\Usergroup;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\UnprocessableContentException;
use Elabftw\Models\AbstractEntity;
use Elabftw\Models\Users\Users;
use Elabftw\Models\Config;
use PHPUnit\Framework\Attributes\TestWith;

class CheckTest extends \PHPUnit\Framework\TestCase
{
    public function testPasswordLength(): void
    {
        $this->assertIsString(Check::passwordLength('longpassword'));
        $this->expectException(ImproperActionException::class);
        Check::passwordLength('short');
    }

    public function testId(): void
    {
        $this->assertFalse(Check::id(-42));
        $this->assertFalse(Check::id(0));
        $this->assertEquals(3, Check::id((int) 3.1415926535));
        $this->assertEquals(42, Check::id(42));
    }

    public function testUnit(): void
    {
        $this->assertEquals('g', Check::unit('g'));
        $this->assertEquals('mg', Check::unit('mg'));
        $this->expectException(ImproperActionException::class);
        Check::unit('invalid_unit');
    }

    public function testColor(): void
    {
        $this->assertEquals('aabbcc', Check::color('#AABBCC'));
        $this->assertEquals('aabbcc', Check::color('AABBCC'));
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessage('The color attribute is invalid.');
        Check::color('pwet');
    }

    public function testBookingHours(): void
    {
        $this->assertSame(array(), Check::bookingHours(array()));
        // slots are sorted by day and start time, and touching slots are allowed
        $this->assertSame(
            array(
                array('day' => 1, 'start' => '08:00', 'end' => '12:00'),
                array('day' => 1, 'start' => '12:00', 'end' => '18:00'),
                array('day' => 5, 'start' => '09:00', 'end' => '10:00'),
            ),
            Check::bookingHours(array(
                array('day' => 5, 'start' => '09:00', 'end' => '10:00'),
                array('day' => 1, 'start' => '12:00', 'end' => '18:00'),
                array('day' => 1, 'start' => '08:00', 'end' => '12:00'),
            )),
        );
    }

    #[TestWith(array('[{"day": 1, "start": "08:00", "end": "18:00"}]'), 'not decoded')]
    #[TestWith(array(array('day' => 1, 'start' => '08:00', 'end' => '18:00')), 'not a list')]
    #[TestWith(array(array(array('day' => 8, 'start' => '08:00', 'end' => '18:00'))), 'day 8')]
    #[TestWith(array(array(array('day' => 1, 'start' => "08:00\n", 'end' => '18:00'))), 'time with trailing newline')]
    #[TestWith(array(array(array('day' => 1, 'start' => '08:00', 'end' => '08:00'))), 'start equals end')]
    #[TestWith(array(array(array('day' => 1, 'start' => '08:00', 'end' => '12:00'), array('day' => 1, 'start' => '11:00', 'end' => '14:00'))), 'overlapping slots')]
    public function testInvalidBookingHours(mixed $bookingHours): void
    {
        $this->expectException(ImproperActionException::class);
        Check::bookingHours($bookingHours);
    }

    public function testVisibility(): void
    {
        $this->assertEquals(AbstractEntity::EMPTY_CAN_JSON, Check::visibility(AbstractEntity::EMPTY_CAN_JSON));
        $this->expectException(ImproperActionException::class);
        Check::visibility('pwet');
    }

    public function testIncorrectBase(): void
    {
        $this->expectException(ImproperActionException::class);
        Check::basePermission(12);
    }

    public function testVisibilityIncorrectArray(): void
    {
        $this->expectException(ImproperActionException::class);
        Check::visibility('{"teams": "yep"}');
    }

    public function testVisibilityOnlyAcceptsIds(): void
    {
        $valid = '{"teams": [1, 2], "teamgroups": [3], "users": [4, 5]}';
        $this->assertSame($valid, Check::visibility($valid));
        $invalid = array(
            '{"teams": [], "teamgroups": [], "users": ["1"]}',
            '{"teams": [0], "teamgroups": [], "users": []}',
            '{"teams": [], "teamgroups": [-3], "users": []}',
            '{"teams": [], "teamgroups": [[1]], "users": []}',
            '{"teams": [], "teamgroups": [], "users": [1.5]}',
            '{"teams": [], "teamgroups": [], "users": [null]}',
            '{"teams": [], "teamgroups": [], "users": {"a": 1}}',
        );
        foreach ($invalid as $json) {
            try {
                Check::visibility($json);
                $this->fail('Invalid permissions json was accepted: ' . $json);
            } catch (ImproperActionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAk(): void
    {
        $uuidV1 = '4da7ac2a-a3f0-11ed-bb95-0242ac160008';
        $this->assertEquals($uuidV1, Check::accessKey($uuidV1));
        $uuidV4 = 'f47ac10b-58cc-4372-a567-0e02b2c3d479';
        $this->assertEquals($uuidV4, Check::accessKey($uuidV4));
        $this->expectException(ImproperActionException::class);
        Check::accessKey('pwet');
    }

    public function testDigit(): void
    {
        $this->assertTrue(Check::digit('000000027494555', 5));
        $this->assertTrue(Check::digit('000000021825009', 7));
        $this->assertTrue(Check::digit('000000021694233', 10));
        $this->assertFalse(Check::digit('100000021825009', 7));
    }

    public function testUsergroup(): void
    {
        // simulate a non admin trying to set a usergroup level of admin
        $requester = new Users(3, 2);
        $usergroup = Usergroup::Admin;
        $this->assertEquals(Usergroup::User, Check::usergroup($requester, $usergroup));
    }

    public function testUsergroupPromotionThrows(): void
    {
        // simulate a non-sysadmin trying to promote to sysadmin
        $requester = new Users(3, 2);
        $this->expectException(ImproperActionException::class);
        Check::usergroup($requester, Usergroup::Sysadmin);
    }

    public function testVisibilityBaseNotAllowed(): void
    {
        // simulate config with only 'allow_permission_user' enabled
        $Config = Config::getConfig();
        $Config->patch(Action::Update, array(
            'allow_permission_user' => '1',
            'allow_permission_team' => '0',
            'allow_permission_organization' => '0',
            'allow_permission_full' => '0',
            'allow_permission_useronly' => '0',
        ));
        // Team is not in allowed list
        $base = BasePermissions::Team;
        $this->expectException(UnprocessableContentException::class);
        Check::basePermission($base->value);
    }

    public function testVisibilityBaseAllowed(): void
    {
        $Config = Config::getConfig();
        $Config->patch(Action::Update, array(
            'allow_permission_user' => '1',
            'allow_permission_team' => '1',
            'allow_permission_organization' => '1',
            'allow_permission_full' => '1',
            'allow_permission_useronly' => '1',
        ));
        $base = BasePermissions::Team;
        $this->assertEquals($base, Check::basePermission($base->value));
    }
}
