<?php

/**
 * @author Moritz IHLER
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Services;

use Elabftw\Elabftw\Env;
use Elabftw\Exceptions\ImproperActionException;

use function array_map;
use function count;
use function ctype_digit;
use function explode;
use function filter_var;
use function in_array;
use function inet_ntop;
use function inet_pton;
use function preg_match;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

use const FILTER_VALIDATE_IP;

/**
 * The private targets the server operator allows webhooks to reach, read from the
 * WEBHOOK_ALLOWED_PRIVATE_TARGETS environment variable.
 *
 * On premises, the system that should receive the events usually sits in the same private
 * network as eLabFTW, and the address checks of WebhookUrlValidator would refuse it. Which
 * internal hosts the server may call is a decision for whoever runs the server, so this list
 * comes from the environment, and cannot be changed from the web interface or the api.
 *
 * Example: WEBHOOK_ALLOWED_PRIVATE_TARGETS=apps.internal.example,10.20.30.0/24
 *
 * An entry is either a hostname, matched exactly against the host of the webhook url, or an
 * address range in cidr notation (a single address is a range of one), matched against every
 * address the host resolves to. It only ever opens private ranges: loopback, link-local and
 * the other reserved ranges stay closed whatever is listed, see WebhookUrlValidator.
 */
final class WebhookPrivateTargets
{
    public const string ENV_KEY = 'WEBHOOK_ALLOWED_PRIVATE_TARGETS';

    /** the leading bytes of every v4-mapped address, ::ffff:0:0/96 */
    private const string V4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    private const int V4_MAPPED_BITS = 96;

    /**
     * @param array<int, string> $hosts lowercase, without a trailing dot
     * @param array<int, array{0: string, 1: int}> $networks network/prefix pairs
     */
    private function __construct(private readonly array $hosts, private readonly array $networks) {}

    public static function fromEnv(): self
    {
        return self::fromString(Env::asString(self::ENV_KEY));
    }

    /**
     * A malformed entry is refused rather than skipped: an operator who mistyped a range
     * should see why the target is still refused, not wonder about it.
     */
    public static function fromString(string $value): self
    {
        $hosts = array();
        $networks = array();
        foreach (explode(',', $value) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry === '') {
                continue;
            }
            if (str_contains($entry, '/') || filter_var(trim($entry, '[]'), FILTER_VALIDATE_IP) !== false) {
                $networks[] = self::parseNetwork($entry);
                continue;
            }
            $hosts[] = self::parseHost($entry);
        }
        return new self($hosts, $networks);
    }

    public static function none(): self
    {
        return new self(array(), array());
    }

    public function hasHost(string $host): bool
    {
        return in_array(self::normalizeHost($host), $this->hosts, true);
    }

    /**
     * @return array<int, array{0: string, 1: int}>
     */
    public function getNetworks(): array
    {
        return $this->networks;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private static function parseNetwork(string $entry): array
    {
        $parts = explode('/', $entry);
        $address = trim($parts[0], '[]');
        $binary = filter_var($address, FILTER_VALIDATE_IP) !== false ? inet_pton($address) : false;
        if ($binary === false || count($parts) > 2) {
            throw self::invalid($entry);
        }
        $maxPrefix = strlen($binary) * 8;
        $prefix = $parts[1] ?? (string) $maxPrefix;
        if (!ctype_digit($prefix) || (int) $prefix > $maxPrefix) {
            throw self::invalid($entry);
        }
        if (!str_starts_with($binary, self::V4_MAPPED_PREFIX)) {
            return array($address, (int) $prefix);
        }
        // WebhookUrlValidator judges a v4-mapped address (::ffff:a.b.c.d) as the v4 address it
        // carries, so the entry has to be in that form too or it would never match. A prefix
        // that does not cover the mapping itself has no v4 equivalent.
        if ((int) $prefix < self::V4_MAPPED_BITS) {
            throw self::invalid($entry);
        }
        return array(
            (string) inet_ntop(substr($binary, strlen(self::V4_MAPPED_PREFIX))),
            (int) $prefix - self::V4_MAPPED_BITS,
        );
    }

    private static function parseHost(string $entry): string
    {
        $host = self::normalizeHost($entry);
        // no wildcards and no ports: a hostname here names exactly one host
        $labels = array_map(static fn(string $label): bool => preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) === 1, explode('.', $host));
        if ($host === '' || strlen($host) > 253 || in_array(false, $labels, true)) {
            throw self::invalid($entry);
        }
        return $host;
    }

    // a trailing dot names the same host, it must not be a way around an exact match
    private static function normalizeHost(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    private static function invalid(string $entry): ImproperActionException
    {
        return new ImproperActionException(sprintf('Invalid entry in %s: %s', self::ENV_KEY, $entry));
    }
}
