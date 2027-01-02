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

use Elabftw\Enums\WebhookScope;
use Elabftw\Models\Webhooks;
use Elabftw\Models\WebhooksQueue;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_keys;
use function array_slice;
use function filter_var;
use function hash_hmac;
use function implode;
use function max;
use function min;
use function parse_url;
use function sprintf;
use function str_contains;
use function strtolower;
use function time;
use function trim;

use const CURLOPT_RESOLVE;
use const FILTER_VALIDATE_IP;

/**
 * Drains the webhook queue: this is the only place that talks to the outside world.
 *
 * Run every minute by chronos. Two things follow from that: it must not run longer than a
 * minute (or the next tick starts immediately after this one ends), and it must never retry
 * inline, because a target that hangs would otherwise hold up every other target behind it.
 */
final class WebhookDispatcher
{
    public const string SIGNATURE_HEADER = 'X-Elabftw-Signature';

    public const string EVENT_HEADER = 'X-Elabftw-Event';

    public const string DELIVERY_HEADER = 'X-Elabftw-Delivery';

    /** give up on a delivery after this many attempts */
    private const int MAX_ATTEMPTS = 5;

    /** rows taken per round */
    private const int BATCH_SIZE = 20;

    /**
     * Stop taking on work after this many seconds. chronos ticks every 60, and a delivery
     * already under way may still add up to REQUEST_TIMEOUT on top.
     */
    private const int TIME_BUDGET = 45;

    private const int CONNECT_TIMEOUT = 5;

    private const int REQUEST_TIMEOUT = 10;

    private const int FIRST_RETRY_DELAY = 60;

    private const int MAX_RETRY_DELAY = 3600;

    private WebhooksQueue $Queue;

    private Webhooks $Webhooks;

    public function __construct(
        private readonly HttpGetter $httpGetter,
        private readonly WebhookUrlValidator $validator,
    ) {
        $this->Queue = new WebhooksQueue();
        $this->Webhooks = new Webhooks();
    }

    /**
     * @return int number of deliveries that succeeded
     */
    public function send(OutputInterface $output): int
    {
        $deadline = time() + self::TIME_BUDGET;
        $this->Queue->releaseStaleClaims();

        $delivered = 0;
        /**
         * Webhooks set aside for the rest of this run, as id => true. A drain that lost its
         * claim mid flight lands here too, although its target answered: the row belongs to
         * another drain either way, and a drain that hung past the stale window is evidence
         * enough that this target is worth leaving until the next tick.
         *
         * @var array<int, bool> $setAside
         */
        $setAside = array();
        while (time() < $deadline) {
            // a webhook that already failed here is skipped for the rest of the run. One
            // unreachable target with a long backlog would otherwise spend the whole budget
            // waiting out REQUEST_TIMEOUT per row, and the queue is shared by the instance:
            // everyone else's deliveries would wait for it. Its rows stay queued and are due
            // again on the next tick, so nothing is lost, it just does not get to go first.
            $batch = $this->Queue->claim(self::BATCH_SIZE, array_keys($setAside));
            if (empty($batch)) {
                break;
            }
            foreach ($batch as $index => $row) {
                // the deadline has to be checked per row, not per batch: a batch of slow
                // targets would otherwise run for batch size times the request timeout, and
                // the next chronos tick would start on top of this one
                if (time() >= $deadline) {
                    $this->Queue->release(array_slice($batch, $index));
                    break 2;
                }
                $webhookId = (int) $row['webhook_id'];
                // the batch was claimed before this webhook failed, so its remaining rows are
                // already in hand: hand them back rather than spend a timeout each on them
                if (isset($setAside[$webhookId])) {
                    $this->Queue->release(array($row));
                    continue;
                }
                if ($this->deliver($row, $output)) {
                    $delivered++;
                    continue;
                }
                $setAside[$webhookId] = true;
            }
        }
        $this->Queue->pruneDelivered();

        return $delivered;
    }

    private function deliver(array $row, OutputInterface $output): bool
    {
        $id = $row['id'];
        $token = (string) $row['claim_token'];
        $webhookId = $row['webhook_id'];
        $body = (string) $row['body'];
        try {
            // getResolveList validates the destination and pins the resolved addresses below.
            /** @psalm-taint-escape ssrf */
            $url = (string) $row['url'];
            // the address checks are redone here, not just when the webhook was configured:
            // the row may have been queued minutes ago, and dns for a host that was public
            // then can answer with an internal address now
            $resolved = $this->getResolveList($url, WebhookScope::from((int) $row['scope']));
            $response = $this->httpGetter->post($url, $this->getOptions($row, $body, $resolved));
            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                if (!$this->Queue->markDelivered($id, $token)) {
                    // another drain owns this row now, its result is the one that counts
                    return false;
                }
                $this->Webhooks->recordSuccess($webhookId);
                return true;
            }
            $this->handleFailure($id, $token, $webhookId, $row['attempts'], sprintf('target answered %d', $status), $output);
        } catch (Throwable $e) {
            $this->handleFailure($id, $token, $webhookId, $row['attempts'], $e->getMessage(), $output);
        }
        return false;
    }

    private function handleFailure(int $id, string $token, int $webhookId, int $attempts, string $error, OutputInterface $output): void
    {
        if ($attempts < self::MAX_ATTEMPTS) {
            $this->Queue->markRetry($id, $token, $error, $this->getRetryDelay($attempts));
            return;
        }
        if (!$this->Queue->markFailed($id, $token, $error)) {
            return;
        }
        $disabled = $this->Webhooks->recordFailure($webhookId, $error);
        if ($output->isVerbose()) {
            $output->writeln(sprintf(
                'webhook %d: delivery %d gave up after %d attempts (%s)%s',
                $webhookId,
                $id,
                $attempts,
                $error,
                $disabled ? ' - webhook disabled' : '',
            ));
        }
    }

    // exponential, so a target that is down for an hour is not hammered every minute
    private function getRetryDelay(int $attempts): int
    {
        // shift rather than ** so the result stays an int, both analysers insist on that
        $steps = min(max($attempts - 1, 0), 16);
        return min(self::FIRST_RETRY_DELAY << $steps, self::MAX_RETRY_DELAY);
    }

    /**
     * @param array<int, string> $resolved
     */
    private function getOptions(array $row, string $body, array $resolved): array
    {
        return array(
            'body' => $body,
            'headers' => array(
                'Content-Type' => 'application/json',
                'User-Agent' => 'eLabFTW-Webhook',
                // signature is over the raw body, so a receiver can verify without reparsing
                self::SIGNATURE_HEADER => 'sha256=' . hash_hmac('sha256', $body, WebhookSecret::decrypt((string) $row['secret'])),
                self::EVENT_HEADER => (string) $row['event'],
                self::DELIVERY_HEADER => (string) $row['event_id'],
            ),
            // a redirect would take us to a host that never passed the address checks
            'allow_redirects' => false,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'timeout' => self::REQUEST_TIMEOUT,
            // a non 2xx answer is a failed delivery, not an exception to unwind
            'http_errors' => false,
            // pin the connection to the addresses that were just checked, otherwise a second
            // dns answer could send the request somewhere else entirely.
            // The pinning is only end to end when curl resolves the name itself: a direct
            // connection, or a proxy mode that resolves locally (socks4, socks5). With an http
            // proxy or socks4a/socks5h the proxy resolves the host on its own and this entry
            // has no effect on where the request lands.
            'curl' => array(CURLOPT_RESOLVE => $resolved),
        );
    }

    /**
     * Resolve the target and check every address it answers with, returning curl's
     * host:port:address form so the connection can be pinned to what was checked.
     *
     * @return array<int, string>
     */
    private function getResolveList(string $url, WebhookScope $scope): array
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host'])) {
            return array();
        }
        $host = strtolower(trim($parts['host'], '[]'));
        // an address literal has no name to rebind, so there is nothing to pin: curl resolves
        // it to itself. Building an entry here would only hand curl a host part containing
        // colons, which it cannot read. It is still checked: the allowed private targets come
        // from the environment, and an operator who removes one expects deliveries to stop.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->validator->resolve($host, $scope);
            return array();
        }
        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? 'https') === 'http' ? 80 : 443);
        $addresses = array();
        foreach ($this->validator->resolve($host, $scope) as $address) {
            // curl splits the entry on colons, so an ipv6 address has to be bracketed or the
            // entry is misread and the pinning quietly stops working
            $addresses[] = str_contains($address, ':') ? sprintf('[%s]', $address) : $address;
        }
        if (empty($addresses)) {
            return array();
        }
        // one entry per host and port, with the addresses comma separated: repeating the
        // same host and port in several entries makes curl keep only one of them
        return array(sprintf('%s:%d:%s', $host, $port, implode(',', $addresses)));
    }
}
