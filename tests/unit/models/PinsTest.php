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

use Elabftw\Traits\TestsUtilsTrait;

use function count;

class PinsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Experiments $Experiments;

    private Items $Items;

    private Templates $Templates;

    protected function setUp(): void
    {
        $this->Experiments = $this->getFreshExperiment();
        $this->Items = $this->getFreshItem();
        $this->Templates = $this->getFreshTemplate();
    }

    public function testTogglePin(): void
    {
        $this->checkTogglePin(new Pins($this->Experiments));
        $this->checkTogglePin(new Pins($this->Items));

        $Pins = new Pins($this->Templates);
        $this->assertFalse($Pins->isPinned());
        $before = count($Pins->readAll());
        $Pins->togglePin();
        $this->assertTrue($Pins->isPinned());
        $this->assertCount($before + 1, $Pins->readAll());
    }

    public function testDuplicateIsNotPinned(): void
    {
        $this->checkDuplicateIsNotPinned($this->Experiments);
        $this->checkDuplicateIsNotPinned($this->Items);
    }

    public function testTemplateIsAlwaysPinnedWhenCreated(): void
    {
        $fresh = $this->duplicateEntity($this->Templates);
        $this->assertFalse(new Pins($fresh)->isPinned());
    }

    // other tests can leave entities pinned for the same user, so compare with what was already there
    private function checkTogglePin(Pins $Pins): void
    {
        $before = count($Pins->readAll());
        $Pins->togglePin();
        $this->assertTrue($Pins->isPinned());
        $this->assertCount($before + 1, $Pins->readAll());
        $Pins->togglePin();
        $this->assertFalse($Pins->isPinned());
        $this->assertCount($before, $Pins->readAll());
    }

    private function checkDuplicateIsNotPinned(Experiments | Items $entity): void
    {
        $fresh = $this->duplicateEntity($entity);
        $this->assertFalse(new Pins($fresh)->isPinned());
    }

    private function duplicateEntity(AbstractEntity $entity): AbstractEntity
    {
        $newId = $entity->duplicate();
        $fresh = clone $entity;
        $fresh->setId($newId);

        return $fresh;
    }
}
