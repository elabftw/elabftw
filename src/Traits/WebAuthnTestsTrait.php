<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Traits;

use Elabftw\Auth\TotpEnrollmentProof;
use Elabftw\Elabftw\Db;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Models\WebAuthnCredentials;
use Elabftw\Services\WebAuthnHelper;
use OpenSSLAsymmetricKey;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function array_merge;
use function base64_encode;
use function chr;
use function count;
use function hash;
use function is_array;
use function is_int;
use function json_decode;
use function json_encode;
use function openssl_pkey_get_details;
use function openssl_pkey_new;
use function openssl_sign;
use function pack;
use function random_bytes;
use function rtrim;
use function str_pad;
use function str_repeat;
use function strlen;
use function strtr;

use const OPENSSL_ALGO_SHA256;
use const OPENSSL_KEYTYPE_EC;

/**
 * A software authenticator (ES256, "none" attestation) producing what a browser sends after navigator.credentials, for tests.
 * Responses are always correctly signed for the client data they carry, so a test can only fail on the check it targets.
 */
trait WebAuthnTestsTrait
{
    use TestsUtilsTrait;

    protected const string ORIGIN = 'https://elab.example.org';

    protected Db $Db;

    protected Session $Session;

    protected MockClock $clock;

    protected int $userid;

    protected WebAuthnCredentials $credentials;

    protected WebAuthnHelper $helper;

    protected TotpEnrollmentProof $proof;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
        $this->userid = $this->getUserWithoutSecondFactor(1)->getUserid();
        $this->Session = new Session(new MockArraySessionStorage());
        $this->clock = new MockClock('2026-01-01 12:00:00');
        $this->credentials = new WebAuthnCredentials($this->userid);
        $this->helper = new WebAuthnHelper($this->Session, self::ORIGIN, $this->clock);
        $this->proof = new TotpEnrollmentProof($this->Session, $this->clock);
    }

    protected function tearDown(): void
    {
        $this->Db->rollBack();
    }

    protected function registrationOptions(string $context = WebAuthnHelper::CONTEXT_SETTINGS): stdClass
    {
        return $this->helper->getCreateArgs($this->userid, 'user@example.org', 'User', array(), $context);
    }

    protected function assertRefused(callable $fn): InvalidWebAuthnResponseException
    {
        try {
            $fn();
        } catch (InvalidWebAuthnResponseException $e) {
            self::assertNotSame('', $e->getMessage());
            return $e;
        }
        self::fail('The response was accepted.');
    }

    /**
     * @return array{key: OpenSSLAsymmetricKey, credentialId: string}
     */
    protected function newSoftwareKey(): array
    {
        $key = openssl_pkey_new(array('curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC));
        if ($key === false) {
            throw new RuntimeException('Could not create a key.');
        }
        return array('key' => $key, 'credentialId' => random_bytes(32));
    }

    /**
     * Answer to navigator.credentials.create()
     *
     * @param array{key: OpenSSLAsymmetricKey, credentialId: string} $softwareKey
     * @param array<string, mixed> $clientDataOverrides
     */
    protected function makeRegistrationResponse(stdClass $createArgs, array $softwareKey, string $origin, array $clientDataOverrides = array()): string
    {
        $publicKey = self::normalizeArgs($createArgs)->publicKey;
        $clientData = self::makeClientData('webauthn.create', $publicKey->challenge, $origin, $clientDataOverrides);
        $details = openssl_pkey_get_details($softwareKey['key']);
        if (!is_array($details)) {
            throw new RuntimeException('Could not read the key.');
        }
        $cose = self::cbor(array(
            1 => 2,
            3 => -7,
            -1 => 1,
            -2 => array('bytes' => self::coordinate($details['ec']['x'])),
            -3 => array('bytes' => self::coordinate($details['ec']['y'])),
        ));
        $credentialId = $softwareKey['credentialId'];
        // flags: user present (0x01) and attested credential data included (0x40)
        $authData = hash('sha256', $publicKey->rp->id, true) . chr(0x41) . pack('N', 0)
            . str_repeat("\0", 16) . pack('n', strlen($credentialId)) . $credentialId . $cose;
        $attestation = self::cbor(array('fmt' => 'none', 'attStmt' => array(), 'authData' => array('bytes' => $authData)));

        return (string) json_encode(array(
            'id' => self::b64u($credentialId),
            'clientDataJSON' => self::b64u($clientData),
            'attestationObject' => self::b64u($attestation),
        ));
    }

    /**
     * Answer to navigator.credentials.get()
     *
     * @param array{key: OpenSSLAsymmetricKey, credentialId: string} $softwareKey
     * @param array<string, mixed> $clientDataOverrides
     */
    protected function makeAssertionResponse(stdClass $getArgs, array $softwareKey, string $origin, int $signCount, ?string $userHandle = null, array $clientDataOverrides = array()): string
    {
        $publicKey = self::normalizeArgs($getArgs)->publicKey;
        $clientData = self::makeClientData('webauthn.get', $publicKey->challenge, $origin, $clientDataOverrides);
        // flags: user present
        $authData = hash('sha256', $publicKey->rpId, true) . chr(0x01) . pack('N', $signCount);
        if (!openssl_sign($authData . hash('sha256', $clientData, true), $signature, $softwareKey['key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign.');
        }

        return (string) json_encode(array(
            'id' => self::b64u($softwareKey['credentialId']),
            'clientDataJSON' => self::b64u($clientData),
            'authenticatorData' => self::b64u($authData),
            'signature' => self::b64u($signature),
            'userHandle' => $userHandle === null ? null : self::b64u($userHandle),
        ));
    }

    /**
     * OpenSSL gives a P-256 coordinate as an integer without its leading zero bytes, about once in 128 keys,
     * but a COSE key needs exactly 32 bytes: without padding the registration randomly fails
     */
    private static function coordinate(string $bytes): string
    {
        return str_pad($bytes, 32, "\0", STR_PAD_LEFT);
    }

    /**
     * The options as the browser receives them: binary values as base64url strings
     */
    private static function normalizeArgs(stdClass $args): stdClass
    {
        return json_decode((string) json_encode($args), false);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function makeClientData(string $type, string $challenge, string $origin, array $overrides): string
    {
        return (string) json_encode(array_merge(
            array('type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false),
            $overrides,
        ));
    }

    private static function b64u(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /**
     * Minimal CBOR encoder: ints, text strings, byte strings (as array('bytes' => ...)) and maps
     */
    private static function cbor(mixed $value): string
    {
        $head = static function (int $major, int $length): string {
            if ($length < 24) {
                return chr(($major << 5) | $length);
            }
            if ($length < 256) {
                return chr(($major << 5) | 24) . chr($length);
            }
            return chr(($major << 5) | 25) . pack('n', $length);
        };
        if (is_int($value)) {
            return $value >= 0 ? $head(0, $value) : $head(1, -1 - $value);
        }
        if (is_array($value) && count($value) === 1 && isset($value['bytes'])) {
            return $head(2, strlen($value['bytes'])) . $value['bytes'];
        }
        if (is_array($value)) {
            $out = $head(5, count($value));
            foreach ($value as $key => $item) {
                $out .= self::cbor($key) . self::cbor($item);
            }
            return $out;
        }
        return $head(3, strlen((string) $value)) . $value;
    }
}
