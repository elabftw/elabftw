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
use PDO;
use PHPUnit\Framework\TestCase;

use function random_bytes;

final class MfaPolicyTest extends TestCase
{
    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->setMfaSecret(null);
        new WebAuthnCredentials(1)->destroyAll();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testExistingSecretAlwaysRequiresMfa(): void
    {
        $this->setMfaSecret('configured-secret');

        self::assertTrue(
            new MfaPolicy(EnforceMfa::Disabled)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testEveryoneRequiresMfa(): void
    {
        self::assertTrue(
            new MfaPolicy(EnforceMfa::Everyone)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testSysadminPolicyUsesSysadminFlag(): void
    {
        $this->setSysadmin(1);
        self::assertTrue(
            new MfaPolicy(EnforceMfa::SysAdmins)->isRequired(new Users(1), AuthMethod::Local),
        );

        $this->setSysadmin(0);
        self::assertFalse(
            new MfaPolicy(EnforceMfa::SysAdmins)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testAdminPolicyUsesTeamAdministration(): void
    {
        $this->setTeamAdmin(1);
        self::assertTrue(
            new MfaPolicy(EnforceMfa::Admins)->isRequired(new Users(1), AuthMethod::Local),
        );

        $this->setTeamAdmin(0);
        self::assertFalse(
            new MfaPolicy(EnforceMfa::Admins)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testDisabledPolicyDoesNotRequireMfa(): void
    {
        self::assertFalse(
            new MfaPolicy(EnforceMfa::Disabled)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testLocalOnlyPolicyEnforcesMfaForLocalAuth(): void
    {
        self::assertTrue(
            new MfaPolicy(EnforceMfa::Everyone, true)->isRequired(new Users(1), AuthMethod::Local),
        );
    }

    public function testLocalOnlyPolicySkipsMfaForOtherAuthMethods(): void
    {
        $Policy = new MfaPolicy(EnforceMfa::Everyone, true);
        self::assertFalse($Policy->isRequired(new Users(1), AuthMethod::Saml));
        self::assertFalse($Policy->isRequired(new Users(1), AuthMethod::Ldap));
        self::assertFalse($Policy->isRequired(new Users(1), AuthMethod::External));
    }

    public function testLocalOnlyPolicyStillRequiresMfaWithExistingSecret(): void
    {
        $this->setMfaSecret('configured-secret');

        self::assertTrue(
            new MfaPolicy(EnforceMfa::Everyone, true)->isRequired(new Users(1), AuthMethod::Saml),
        );
    }

    public function testEnforcementAppliesToAllAuthMethodsByDefault(): void
    {
        self::assertTrue(
            new MfaPolicy(EnforceMfa::Everyone)->isRequired(new Users(1), AuthMethod::Saml),
        );
    }

    public function testRegisteredSecurityKeyAlwaysRequiresMfa(): void
    {
        new WebAuthnCredentials(1)->create(random_bytes(16), 'pem', null, 'test key');

        $Policy = new MfaPolicy(EnforceMfa::Disabled, true);
        self::assertTrue($Policy->isRequired(new Users(1), AuthMethod::Local));
        self::assertTrue($Policy->isRequired(new Users(1), AuthMethod::Saml));
        self::assertFalse($Policy->isWebAuthnRequired(new Users(1)));
    }

    public function testEnforcedSecurityKeyAppliesToAllAuthMethods(): void
    {
        // enforcing 2FA only for local auth does not exempt users from the security key requirement
        $Policy = new MfaPolicy(EnforceMfa::Disabled, true, EnforceMfa::Everyone);
        foreach (AuthMethod::cases() as $authMethod) {
            self::assertTrue($Policy->isRequired(new Users(1), $authMethod));
        }
        self::assertTrue($Policy->isWebAuthnRequired(new Users(1)));
    }

    public function testEnforcedSecurityKeyFollowsRoles(): void
    {
        $Policy = new MfaPolicy(EnforceMfa::Disabled, false, EnforceMfa::SysAdmins);

        $this->setSysadmin(1);
        self::assertTrue($Policy->isWebAuthnRequired(new Users(1)));
        self::assertTrue($Policy->isRequired(new Users(1), AuthMethod::Ldap));

        $this->setSysadmin(0);
        self::assertFalse($Policy->isWebAuthnRequired(new Users(1)));
        self::assertFalse($Policy->isRequired(new Users(1), AuthMethod::Ldap));
    }

    private function setMfaSecret(?string $secret): void
    {
        $req = $this->Db->prepare(
            'UPDATE users SET mfa_secret = :secret WHERE userid = 1',
        );
        $req->bindValue(
            ':secret',
            $secret,
            $secret === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
        );
        $this->Db->execute($req);
    }

    private function setSysadmin(int $isSysadmin): void
    {
        $req = $this->Db->prepare(
            'UPDATE users SET is_sysadmin = :is_sysadmin WHERE userid = 1',
        );
        $req->bindValue(':is_sysadmin', $isSysadmin, PDO::PARAM_INT);
        $this->Db->execute($req);
    }

    private function setTeamAdmin(int $isAdmin): void
    {
        $req = $this->Db->prepare(
            'UPDATE users2teams SET is_admin = :is_admin WHERE users_id = 1',
        );
        $req->bindValue(':is_admin', $isAdmin, PDO::PARAM_INT);
        $this->Db->execute($req);
    }
}
