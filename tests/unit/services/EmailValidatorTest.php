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

use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\TestWith;

class EmailValidatorTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    #[TestWith(array('blah@example.com', null), 'unrestricted')]
    #[TestWith(array('yolololol@yopmail.com', 'yopmail.com'), 'allowed domain')]
    #[TestWith(array('yolololol@institute.department.Example.Org', '*.example.org'), 'wildcard')]
    public function testAcceptsValidEmail(string $email, ?string $domain): void
    {
        $EmailValidator = new EmailValidator($email, emailDomain: $domain);
        $this->assertSame($email, $EmailValidator->validate());
    }

    public function testDomainIsEmptyString(): void
    {
        $email = 'blah@example.com';
        $EmailValidator = new EmailValidator($email, emailDomain: '');
        $this->assertEquals($email, $EmailValidator->validate());
    }

    public function testAdminsImportUsers(): void
    {
        $user = $this->getRandomUserInTeam(1);
        $email = $user->userData['email'];
        $EmailValidator = new EmailValidator($email, adminsImportUsers: true);
        $this->expectException(ImproperActionException::class);
        $EmailValidator->validate();
    }

    #[TestWith(array('blahexample.com', null), 'malformed')]
    #[TestWith(array('tata@yopmail.com', null), 'duplicate')]
    #[TestWith(array('yolololol@yopmail.com', 'example.org'), 'forbidden domain')]
    public function testRejectsInvalidEmail(string $email, ?string $domain): void
    {
        $EmailValidator = new EmailValidator($email, emailDomain: $domain);
        $this->expectException(ImproperActionException::class);
        $EmailValidator->validate();
    }

    public function testWildcardDomainDoesNotMatchApex(): void
    {
        $EmailValidator = new EmailValidator('yolololol@example.org', false, '*.example.org');
        $this->expectException(ImproperActionException::class);
        $this->expectExceptionMessageMatches('/This email domain is not allowed/');
        $EmailValidator->validate();
    }

    public function testSkipValidation(): void
    {
        $email = 'a@newdomain.com';
        $EmailValidator = new EmailValidator($email, false, 'yopmail.com', skipDomainValidation: true);
        $this->assertEquals($email, $EmailValidator->validate());
    }
}
