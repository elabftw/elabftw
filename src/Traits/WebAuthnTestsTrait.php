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

use OpenSSLAsymmetricKey;
use RuntimeException;
use stdClass;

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
            -2 => array('bytes' => $details['ec']['x']),
            -3 => array('bytes' => $details['ec']['y']),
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
