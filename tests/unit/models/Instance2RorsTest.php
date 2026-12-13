<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Enums\Action;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Params\BaseQueryParams;
use Elabftw\Traits\TestsUtilsTrait;
use Symfony\Component\HttpFoundation\InputBag;

use function array_filter;
use function count;

class Instance2RorsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Instance2Rors $Instance2Rors;

    private string $ror;

    protected function setUp(): void
    {
        $this->ror = '05kxdq627';
        $this->Instance2Rors = new Instance2Rors(true, $this->ror);
    }

    public function testGetApiPath(): void
    {
        $this->assertStringEndsWith('rors/', $this->Instance2Rors->getApiPath());
    }

    public function testAll(): void
    {
        $rors = $this->Instance2Rors->readAll();
        $initialCount = count($rors);
        $this->Instance2Rors->postAction(Action::Create, array());
        $this->assertEquals($initialCount + 1, count($this->Instance2Rors->readAll()));
        $this->assertEquals($this->ror, $this->Instance2Rors->readOne()['ror']);
        $this->Instance2Rors->destroy();
        $this->assertEquals($initialCount, count($this->Instance2Rors->readAll()));
    }

    public function testReadAllScopes(): void
    {
        $this->Instance2Rors->postAction(Action::Create, array());
        $Teams2Rors = new Teams2Rors(3, true, $this->ror);
        $Teams2Rors->postAction(Action::Create, array());
        $rors = $this->Instance2Rors->readAll(new BaseQueryParams(new InputBag(array('scope' => 'all'))));
        $instance = array_filter($rors, fn(array $row): bool => $row['teams_id'] === null && $row['ror'] === $this->ror);
        $team = array_filter($rors, fn(array $row): bool => (int) $row['teams_id'] === 3 && $row['ror'] === $this->ror);
        $this->assertCount(1, $instance);
        $this->assertCount(1, $team);
        $Teams2Rors->destroy();
        $this->Instance2Rors->destroy();
    }

    public function testReadAllScopesNotSysadmin(): void
    {
        $Instance2Rors = new Instance2Rors(false);
        $this->expectException(ForbiddenException::class);
        $Instance2Rors->readAll(new BaseQueryParams(new InputBag(array('scope' => 'all'))));
    }

    public function testNotSysadmin(): void
    {
        $Instance2Rors = new Instance2Rors(false, $this->ror);
        $this->expectException(ForbiddenException::class);
        $Instance2Rors->postAction(Action::Create, array());
    }

    public function testInvalidCreate(): void
    {
        $Instance2Rors = new Instance2Rors(true);
        $this->expectException(ImproperActionException::class);
        $Instance2Rors->postAction(Action::Create, array());
    }

    public function testInvalidRor(): void
    {
        $this->expectException(ImproperActionException::class);
        new Instance2Rors(true, 'not a ror');
    }
}
