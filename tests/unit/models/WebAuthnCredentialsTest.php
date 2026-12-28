<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\ResourceNotFoundException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

use function random_bytes;
use function str_repeat;
use function strlen;

class WebAuthnCredentialsTest extends TestCase
{
    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        new WebAuthnCredentials(1)->destroyAll();
        new WebAuthnCredentials(2)->destroyAll();
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    public function testCreateAndRead(): void
    {
        $Credentials = new WebAuthnCredentials(1);
        self::assertFalse($Credentials->hasAny());

        // binary ids, including bytes that are not valid utf-8
        $credentialId = "\xff\x00\xfe" . random_bytes(29);
        $id = $Credentials->create($credentialId, 'pem', null, '  ');

        self::assertTrue($Credentials->hasAny());
        self::assertSame(array($credentialId), $Credentials->getCredentialIds());
        $all = $Credentials->readAll();
        self::assertCount(1, $all);
        // empty names get a default one
        self::assertNotSame('', $all[0]['name']);
        self::assertArrayNotHasKey('public_key', $all[0]);

        $credential = $Credentials->readOneByCredentialId($credentialId);
        self::assertSame($id, $credential['id']);
        self::assertSame('pem', $credential['public_key']);
        self::assertNull($credential['sign_count']);
    }

    #[TestWith(array(1), 'same account')]
    #[TestWith(array(2), 'another account')]
    public function testCreateRefusesAKeyRegisteredByAnyone(int $userid): void
    {
        $credentialId = random_bytes(32);
        $owner = new WebAuthnCredentials(1);
        $owner->create($credentialId, 'pem', null, 'key');

        try {
            new WebAuthnCredentials($userid)->create($credentialId, 'pem', null, 'key');
            self::fail('A duplicate credential was saved.');
        } catch (InvalidWebAuthnResponseException) {
            self::assertSame(array($credentialId), $owner->getCredentialIds());
            self::assertFalse(new WebAuthnCredentials(2)->hasAny());
        }
    }

    public function testUserHandleIsRandomStableAndPerUser(): void
    {
        $Credentials = new WebAuthnCredentials(1);
        $this->clearUserHandles();
        self::assertNull($Credentials->readUserHandle());

        $handle = $Credentials->getOrCreateUserHandle();
        self::assertSame(32, strlen($handle));
        self::assertNotSame('1', $handle);
        // created once, then reused, so every key of the user gets the same one
        self::assertSame($handle, $Credentials->getOrCreateUserHandle());
        self::assertSame($handle, $Credentials->readUserHandle());
        // it survives the removal of all the keys
        $Credentials->destroyAll();
        self::assertSame($handle, $Credentials->readUserHandle());

        self::assertNotSame($handle, new WebAuthnCredentials(2)->getOrCreateUserHandle());
    }

    public function testCredentialIdsAreCaseSensitive(): void
    {
        $Credentials = new WebAuthnCredentials(1);
        $Credentials->create(str_repeat('a', 16), 'pem', null, 'lower');
        $Credentials->create(str_repeat('A', 16), 'pem', null, 'upper');

        self::assertCount(2, $Credentials->getCredentialIds());
    }

    public function testCannotReadCredentialOfAnotherUser(): void
    {
        $credentialId = random_bytes(32);
        new WebAuthnCredentials(2)->create($credentialId, 'pem', null, 'other');

        $this->expectException(ResourceNotFoundException::class);
        new WebAuthnCredentials(1)->readOneByCredentialId($credentialId);
    }

    public function testRecordUse(): void
    {
        $Credentials = new WebAuthnCredentials(1);
        $credentialId = random_bytes(32);
        $id = $Credentials->create($credentialId, 'pem', 3, 'key');

        $Credentials->recordUse($id, 7);
        self::assertSame(7, $Credentials->readOneByCredentialId($credentialId)['sign_count']);

        $this->expectException(InvalidWebAuthnResponseException::class);
        $Credentials->recordUse($id, 6);
    }

    public function testCounterlessKeyCanBeUsedTwice(): void
    {
        $credentials = new WebAuthnCredentials(1);
        $id = $credentials->create(random_bytes(32), 'pem', null, 'key');
        $credentials->recordUse($id, null);
        $credentials->recordUse($id, null);
        self::assertNotNull($credentials->readAll()[0]['last_used_at']);
    }

    public function testRemovedKeyCannotCompleteAuthentication(): void
    {
        $credentials = new WebAuthnCredentials(1);
        $id = $credentials->create(random_bytes(32), 'pem', null, 'key');
        $credentials->destroy($id);
        $this->expectException(InvalidWebAuthnResponseException::class);
        $credentials->recordUse($id, null);
    }

    public function testDestroy(): void
    {
        $Credentials = new WebAuthnCredentials(1);
        $id = $Credentials->create(random_bytes(32), 'pem', null, 'key');

        // a user cannot delete the key of someone else
        try {
            new WebAuthnCredentials(2)->destroy($id);
            self::fail('Expected ResourceNotFoundException.');
        } catch (ResourceNotFoundException) {
            self::assertTrue($Credentials->hasAny());
        }

        $Credentials->destroy($id);
        self::assertFalse($Credentials->hasAny());
    }

    private function clearUserHandles(): void
    {
        $this->Db->q('DELETE FROM webauthn_user_handles WHERE users_id IN (1, 2)');
    }
}
