<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2024 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Enums\PasswordComplexity;
use Elabftw\Exceptions\ImproperActionException;
use PHPUnit\Framework\Attributes\TestWith;

class PasswordValidatorTest extends \PHPUnit\Framework\TestCase
{
    #[TestWith(array(PasswordComplexity::None, 'abcdefghijkl', 'ab'), 'ASCII length')]
    #[TestWith(array(PasswordComplexity::None, 'みうろねかたへゆのけをけ', 'みうろねか'), 'Japanese length')]
    #[TestWith(array(PasswordComplexity::Medium, 'Abcdefghijkl6', 'Abcdefghijkl'), 'medium complexity')]
    #[TestWith(array(PasswordComplexity::Strong, 'Abcdefghijkl6.', 'Abcdefghijkl6'), 'strong complexity')]
    public function testPasswordPolicy(PasswordComplexity $complexity, string $valid, string $invalid): void
    {
        $this->assertTrue(new PasswordValidator(6, $complexity, $valid)->validate());
        $this->expectException(ImproperActionException::class);
        new PasswordValidator(6, $complexity, $invalid)->validate();
    }

    public function testPasswordWeak(): void
    {
        $this->assertTrue(new PasswordValidator(6, PasswordComplexity::Weak, 'Abcdef')->validate());
        // no capital letters but japanese characters
        $this->assertTrue(new PasswordValidator(6, PasswordComplexity::Weak, 'みうろねのけをけか')->validate());
        $this->expectException(ImproperActionException::class);
        new PasswordValidator(6, PasswordComplexity::Weak, 'abcdefghijkl')->validate();
    }
}
