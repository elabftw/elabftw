<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Auth;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\AuthMethod;
use Elabftw\Enums\EnforceMfa;
use Elabftw\Models\Users\Users;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Traits\TestsUtilsTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use function random_bytes;

final class MfaPolicyTest extends TestCase
{
    use TestsUtilsTrait;

    private Users $user;

    protected function setUp(): void
    {
        Db::getConnection()->beginTransaction();
        $this->user = $this->getUserWithoutSecondFactor(1);
    }

    protected function tearDown(): void
    {
        Db::getConnection()->rollBack();
    }

    #[TestWith(array(EnforceMfa::Disabled, AuthMethod::Local, false, false))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Local, false, true))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Saml, false, true))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Local, true, true))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Saml, true, false))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Ldap, true, false))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::External, true, false))]
    public function testEnforcementWithoutFactors(EnforceMfa $policy, AuthMethod $method, bool $localOnly, bool $required): void
    {
        self::assertSame($required, new MfaPolicy($policy, $localOnly)->isRequired($this->user, $method));
    }

    #[TestWith(array(EnforceMfa::Admins))]
    #[TestWith(array(EnforceMfa::SysAdmins))]
    public function testEnforcementFollowsRoles(EnforceMfa $role): void
    {
        $userid = $this->user->getUserid();
        $mfa = new MfaPolicy($role);
        $keys = new MfaPolicy(EnforceMfa::Disabled, false, $role);
        // Membership in another team can also confer admin rights.
        $db = Db::getConnection();
        $req = $db->prepare('UPDATE users2teams SET is_admin = 0 WHERE users_id = :userid');
        $req->bindValue(':userid', $userid);
        $db->execute($req);
        self::assertFalse($mfa->isRequired($this->user, AuthMethod::Local));
        self::assertFalse($keys->isWebAuthnRequired($this->user));
        self::assertFalse($keys->isRequired($this->user, AuthMethod::Ldap));

        $admin = $role === EnforceMfa::Admins ? $this->getFreshAdminInTeam(1) : $this->getFreshSysadminInTeam(1);
        self::assertTrue($mfa->isRequired($admin, AuthMethod::Local));
        self::assertTrue($keys->isWebAuthnRequired($admin));
        self::assertTrue($keys->isRequired($admin, AuthMethod::Ldap));
    }

    #[TestWith(array(EnforceMfa::Disabled, AuthMethod::Local, false))]
    #[TestWith(array(EnforceMfa::Everyone, AuthMethod::Saml, true))]
    public function testExistingTotpAlwaysRequiresMfa(EnforceMfa $policy, AuthMethod $method, bool $localOnly): void
    {
        $userid = $this->user->getUserid();
        new MfaEnrollment($userid)->enrollTotpAtLogin('configured-secret');
        self::assertTrue(new MfaPolicy($policy, $localOnly)->isRequired(new Users($userid), $method));
    }

    public function testRegisteredSecurityKeyAlwaysRequiresMfa(): void
    {
        $userid = $this->user->getUserid();
        new WebAuthnCredentials($userid)->create(random_bytes(16), 'pem', null, 'test key');
        $user = new Users($userid);
        $policy = new MfaPolicy(EnforceMfa::Disabled, true);
        self::assertTrue($policy->isRequired($user, AuthMethod::Local));
        self::assertTrue($policy->isRequired($user, AuthMethod::Saml));
        self::assertFalse($policy->isWebAuthnRequired($user));
    }

    public function testEnforcedSecurityKeyAppliesToAllAuthMethods(): void
    {
        $policy = new MfaPolicy(EnforceMfa::Disabled, true, EnforceMfa::Everyone);
        foreach (AuthMethod::cases() as $method) {
            self::assertTrue($policy->isRequired($this->user, $method));
        }
        self::assertTrue($policy->isWebAuthnRequired($this->user));
    }
}
