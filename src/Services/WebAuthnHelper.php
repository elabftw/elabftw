<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Services;

use Elabftw\Elabftw\Env;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\WebAuthnCredentials;
use JsonException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use Psr\Clock\ClockInterface;
use stdClass;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function array_key_exists;
use function base64_decode;
use function hash_equals;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function json_decode;
use function parse_url;
use function sprintf;
use function strtolower;
use function strtr;

/**
 * Wrapper around lbuchs/webauthn: generate the options given to navigator.credentials and verify what the browser sends back.
 * One ceremony at a time per session: its challenge is bound to a user and a context, expires, and can only be used once.
 */
final class WebAuthnHelper
{
    public const string CEREMONY_CREATE = 'create';

    public const string CEREMONY_GET = 'get';

    // the second factor step of the login
    public const string CONTEXT_LOGIN = 'login';

    // the settings page of a logged in user
    public const string CONTEXT_SETTINGS = 'settings';

    public const string SESSION_KEY = 'webauthn_ceremony';

    // in seconds, for the browser and the server
    public const int TIMEOUT = 120;

    // a security key is a second factor here: the password (or IdP) already did the identification,
    // so don't make users type a PIN on top of it
    private const string USER_VERIFICATION = 'discouraged';

    // the library keeps its first challenge for the life of the instance: each new ceremony needs a new instance
    private WebAuthn $WebAuthn;

    private readonly string $rpId;

    private readonly string $expectedOrigin;

    public function __construct(
        private readonly SessionInterface $Session,
        ?string $siteUrl = null,
        private readonly ClockInterface $clock = new NativeClock(),
    ) {
        $url = parse_url($siteUrl ?? Env::asUrl('SITE_URL'));
        if (!is_array($url) || !isset($url['scheme'], $url['host'])) {
            throw new ImproperActionException('Error fetching SITE_URL: malformed URL.');
        }
        $scheme = strtolower($url['scheme']);
        // the relying party id must be the domain users see in their browser
        $this->rpId = strtolower($url['host']);
        // browsers serialize the origin without the default port
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $port = $url['port'] ?? $defaultPort;
        $this->expectedOrigin = $port === $defaultPort
            ? sprintf('%s://%s', $scheme, $this->rpId)
            : sprintf('%s://%s:%d', $scheme, $this->rpId, $port);
        $this->WebAuthn = $this->newWebAuthn();
    }

    /**
     * Options for navigator.credentials.create()
     *
     * @param array<string> $excludeCredentialIds binary ids of keys already registered, so they are not registered twice
     */
    public function getCreateArgs(int $userid, string $userName, string $displayName, array $excludeCredentialIds, string $context): stdClass
    {
        $this->WebAuthn = $this->newWebAuthn();
        $args = $this->WebAuthn->getCreateArgs(
            self::getUserHandle($userid),
            $userName,
            $displayName,
            self::TIMEOUT,
            false,
            self::USER_VERIFICATION,
            null,
            $excludeCredentialIds,
        );
        $this->storeChallenge(self::CEREMONY_CREATE, $userid, $context);

        return $args;
    }

    /**
     * Options for navigator.credentials.get(), always during login
     *
     * @param array<string> $credentialIds binary ids of the keys of the user
     */
    public function getGetArgs(int $userid, array $credentialIds): stdClass
    {
        $this->WebAuthn = $this->newWebAuthn();
        $args = $this->WebAuthn->getGetArgs(
            $credentialIds,
            self::TIMEOUT,
            requireUserVerification: self::USER_VERIFICATION,
        );
        $this->storeChallenge(self::CEREMONY_GET, $userid, self::CONTEXT_LOGIN);

        return $args;
    }

    /**
     * Which ceremony the browser was asked to perform, if any
     */
    public function getPendingCeremony(): ?string
    {
        $state = $this->Session->get(self::SESSION_KEY);
        return is_array($state) && is_string($state['type'] ?? null) ? $state['type'] : null;
    }

    public function clear(): void
    {
        $this->Session->remove(self::SESSION_KEY);
    }

    /**
     * Verify the response of navigator.credentials.create(). Saving the key is up to the caller.
     *
     * @return array{credentialId: string, publicKey: string, signCount: ?int}
     */
    public function verifyRegistration(int $userid, string $response, string $context): array
    {
        $challenge = $this->consumeChallenge(self::CEREMONY_CREATE, $userid, $context);
        $data = $this->decodeResponse($response, array('clientDataJSON', 'attestationObject'));
        $this->checkClientData($data['clientDataJSON']);
        try {
            $result = $this->WebAuthn->processCreate(
                $data['clientDataJSON'],
                $data['attestationObject'],
                $challenge,
                false,
                true,
                // no attestation root certificates are configured: we don't restrict which authenticators can be used
                false,
            );
        } catch (WebAuthnException $e) {
            throw new InvalidWebAuthnResponseException(previous: $e);
        }

        return array(
            'credentialId' => $result->credentialId instanceof ByteBuffer
                ? $result->credentialId->getBinaryString()
                : (string) $result->credentialId,
            'publicKey' => (string) $result->credentialPublicKey,
            'signCount' => $this->WebAuthn->getSignatureCounter(),
        );
    }

    /**
     * Verify the response of navigator.credentials.get() against the keys of the user
     */
    public function authenticate(int $userid, WebAuthnCredentials $credentials, string $response): void
    {
        $challenge = $this->consumeChallenge(self::CEREMONY_GET, $userid, self::CONTEXT_LOGIN);
        $data = $this->decodeResponse($response, array('id', 'clientDataJSON', 'authenticatorData', 'signature'));
        $this->checkClientData($data['clientDataJSON']);

        // when the authenticator sends it, the user handle must be the one we gave it at registration
        if (isset($data['userHandle']) && $data['userHandle'] !== ''
            && !hash_equals(self::getUserHandle($userid), $data['userHandle'])
        ) {
            throw new InvalidWebAuthnResponseException();
        }

        try {
            $credential = $credentials->readOneByCredentialId($data['id']);
        } catch (ResourceNotFoundException $e) {
            throw new InvalidWebAuthnResponseException(previous: $e);
        }

        try {
            $this->WebAuthn->processGet(
                $data['clientDataJSON'],
                $data['authenticatorData'],
                $data['signature'],
                $credential['public_key'],
                $challenge,
                $credential['sign_count'] === null ? null : (int) $credential['sign_count'],
                false,
                true,
            );
        } catch (WebAuthnException $e) {
            throw new InvalidWebAuthnResponseException(previous: $e);
        }

        $credentials->recordUse((int) $credential['id'], $this->WebAuthn->getSignatureCounter());
    }

    private function newWebAuthn(): WebAuthn
    {
        // base64url makes the json directly usable by the browser
        return new WebAuthn('eLabFTW', $this->rpId, null, true);
    }

    private static function getUserHandle(int $userid): string
    {
        return (string) $userid;
    }

    /**
     * The library only checks that the origin ends with the relying party id, whatever the subdomain or the port.
     * Only the exact origin of SITE_URL is accepted, and not from an iframe of another site.
     */
    private function checkClientData(string $clientDataJson): void
    {
        try {
            $clientData = json_decode($clientDataJson, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidWebAuthnResponseException(previous: $e);
        }
        if (!is_array($clientData)
            || !is_string($clientData['origin'] ?? null)
            || $clientData['origin'] !== $this->expectedOrigin
        ) {
            throw new InvalidWebAuthnResponseException();
        }
        if (array_key_exists('crossOrigin', $clientData)
            && (!is_bool($clientData['crossOrigin']) || $clientData['crossOrigin'])
        ) {
            throw new InvalidWebAuthnResponseException();
        }
        if (array_key_exists('topOrigin', $clientData) && $clientData['topOrigin'] !== $this->expectedOrigin) {
            throw new InvalidWebAuthnResponseException();
        }
    }

    private function storeChallenge(string $ceremony, int $userid, string $context): void
    {
        $challenge = $this->WebAuthn->getChallenge();
        if (!$challenge instanceof ByteBuffer) {
            throw new InvalidWebAuthnResponseException();
        }
        // a new ceremony replaces any previous one
        $this->Session->set(self::SESSION_KEY, array(
            'type' => $ceremony,
            'userid' => $userid,
            'context' => $context,
            'challenge' => $challenge->getBinaryString(),
            'expires_at' => $this->clock->now()->getTimestamp() + self::TIMEOUT,
        ));
    }

    /**
     * A challenge is valid for one attempt only, whatever the outcome
     */
    private function consumeChallenge(string $expectedCeremony, int $userid, string $context): string
    {
        $state = $this->Session->get(self::SESSION_KEY);
        $this->clear();
        if (!is_array($state)
            || ($state['type'] ?? null) !== $expectedCeremony
            || ($state['userid'] ?? null) !== $userid
            || ($state['context'] ?? null) !== $context
            || !is_string($state['challenge'] ?? null)
            || $state['challenge'] === ''
            || !is_int($state['expires_at'] ?? null)
            || $this->clock->now()->getTimestamp() > $state['expires_at']
        ) {
            throw new InvalidWebAuthnResponseException();
        }
        return $state['challenge'];
    }

    /**
     * The browser sends a json object with base64url encoded values
     *
     * @param array<string> $requiredKeys
     * @return array<string, string> decoded binary values
     */
    private function decodeResponse(string $response, array $requiredKeys): array
    {
        try {
            $json = json_decode($response, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidWebAuthnResponseException(previous: $e);
        }
        if (!is_array($json)) {
            throw new InvalidWebAuthnResponseException();
        }
        $decoded = array();
        foreach ($json as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            $binary = base64_decode(strtr($value, '-_', '+/'), true);
            if ($binary === false) {
                throw new InvalidWebAuthnResponseException();
            }
            $decoded[(string) $key] = $binary;
        }
        foreach ($requiredKeys as $key) {
            if (!isset($decoded[$key]) || $decoded[$key] === '') {
                throw new InvalidWebAuthnResponseException();
            }
        }
        return $decoded;
    }
}
