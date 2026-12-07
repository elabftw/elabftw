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
use Elabftw\Exceptions\InvalidWebAuthnResponseException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\WebAuthnCredentials;
use JsonException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\WebAuthnException;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

use function base64_decode;
use function hash_equals;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function parse_url;
use function strtr;

use const PHP_URL_HOST;

/**
 * Wrapper around lbuchs/webauthn: generate the options given to navigator.credentials and verify what the browser sends back.
 * The challenge lives in the session and can only be used once.
 */
final class WebAuthnHelper
{
    public const string CEREMONY_CREATE = 'create';

    public const string CEREMONY_GET = 'get';

    private const string CHALLENGE_KEY = 'webauthn_challenge';

    private const string CEREMONY_KEY = 'webauthn_ceremony';

    // in seconds
    private const int TIMEOUT = 120;

    // a security key is a second factor here: the password (or IdP) already did the identification,
    // so don't make users type a PIN on top of it
    private const string USER_VERIFICATION = 'discouraged';

    private readonly WebAuthn $WebAuthn;

    public function __construct(
        private readonly SessionInterface $Session,
        ?string $rpId = null,
    ) {
        // the relying party id must be the domain users see in their browser
        $rpId ??= (string) parse_url(Env::asUrl('SITE_URL'), PHP_URL_HOST);
        // base64url makes the json directly usable by the browser
        $this->WebAuthn = new WebAuthn('eLabFTW', $rpId, null, true);
    }

    /**
     * Options for navigator.credentials.create(), as json
     *
     * @param array<string> $excludeCredentialIds binary ids of keys already registered, so they are not registered twice
     */
    public function getCreateArgs(int $userid, string $userName, string $displayName, array $excludeCredentialIds): string
    {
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
        $this->storeChallenge(self::CEREMONY_CREATE);

        return json_encode($args, JSON_THROW_ON_ERROR);
    }

    /**
     * Options for navigator.credentials.get(), as json
     *
     * @param array<string> $credentialIds binary ids of the keys of the user
     */
    public function getGetArgs(array $credentialIds): string
    {
        $args = $this->WebAuthn->getGetArgs(
            $credentialIds,
            self::TIMEOUT,
            requireUserVerification: self::USER_VERIFICATION,
        );
        $this->storeChallenge(self::CEREMONY_GET);

        return json_encode($args, JSON_THROW_ON_ERROR);
    }

    /**
     * Which ceremony the browser was asked to perform, if any
     */
    public function getPendingCeremony(): ?string
    {
        $ceremony = $this->Session->get(self::CEREMONY_KEY);
        return is_string($ceremony) ? $ceremony : null;
    }

    public function clear(): void
    {
        $this->Session->remove(self::CHALLENGE_KEY);
        $this->Session->remove(self::CEREMONY_KEY);
    }

    /**
     * Verify the response of navigator.credentials.create() and store the new key
     */
    public function register(WebAuthnCredentials $credentials, string $response, string $name): void
    {
        $challenge = $this->consumeChallenge(self::CEREMONY_CREATE);
        $data = $this->decodeResponse($response, array('clientDataJSON', 'attestationObject'));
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
        $credentialId = $result->credentialId instanceof ByteBuffer
            ? $result->credentialId->getBinaryString()
            : (string) $result->credentialId;
        $credentials->create(
            $credentialId,
            (string) $result->credentialPublicKey,
            $this->WebAuthn->getSignatureCounter(),
            $name,
        );
    }

    /**
     * Verify the response of navigator.credentials.get() against the keys of the user
     */
    public function authenticate(int $userid, WebAuthnCredentials $credentials, string $response): void
    {
        $challenge = $this->consumeChallenge(self::CEREMONY_GET);
        $data = $this->decodeResponse($response, array('id', 'clientDataJSON', 'authenticatorData', 'signature'));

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

    private static function getUserHandle(int $userid): string
    {
        return (string) $userid;
    }

    private function storeChallenge(string $ceremony): void
    {
        $challenge = $this->WebAuthn->getChallenge();
        if (!$challenge instanceof ByteBuffer) {
            throw new InvalidWebAuthnResponseException();
        }
        $this->Session->set(self::CHALLENGE_KEY, $challenge->getBinaryString());
        $this->Session->set(self::CEREMONY_KEY, $ceremony);
    }

    /**
     * A challenge is valid for one attempt only, whatever the outcome
     */
    private function consumeChallenge(string $expectedCeremony): string
    {
        $challenge = $this->Session->get(self::CHALLENGE_KEY);
        $ceremony = $this->getPendingCeremony();
        $this->clear();
        if (!is_string($challenge) || $challenge === '' || $ceremony !== $expectedCeremony) {
            throw new InvalidWebAuthnResponseException();
        }
        return $challenge;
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
