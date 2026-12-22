<?php

/**
 * @author Moritz IHLER
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\WebhookEvent;
use Elabftw\Enums\WebhookScope;
use Elabftw\Enums\WebhookState;
use PDO;

use function array_keys;
use function array_values;
use function bin2hex;
use function implode;
use function json_encode;
use function mb_substr;
use function random_bytes;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * The webhooks_queue table: one row per delivery, so a slow or broken target only affects
 * its own rows.
 *
 * Nothing here talks HTTP. Rows are inserted during a normal request (cheap: a single
 * insert ... select per event) and drained out of band by the webhooks:send command.
 */
final class WebhooksQueue
{
    /** rows in Sending state older than this are considered abandoned by a crashed drain */
    public const int STALE_CLAIM_MINUTES = 10;

    /** delivered rows are kept this long, as a delivery log for the admin */
    public const int KEEP_DELIVERED_DAYS = 7;

    private Db $Db;

    public function __construct()
    {
        $this->Db = Db::getConnection();
    }

    /**
     * Insert one row per webhook that is entitled to this event and subscribed to it.
     *
     * The entitlement rules are deliberately restrictive for a first version: an instance
     * webhook sees everything, a team webhook sees its own team, and a user webhook sees only
     * entries owned by that user. Widening this later is harmless, narrowing it would break
     * existing integrations.
     *
     * @return int number of deliveries queued
     */
    public function fanout(WebhookEvent $event, array $payload, int $teamId, int $ownerId): int
    {
        // Selection and insert are one statement on purpose. A single statement is atomic in
        // InnoDB whether or not the caller already opened a transaction, so a failure cannot
        // leave the event queued for some webhooks and not for others. With a loop of inserts
        // inside the caller's transaction, a partial fanout would have been committed along
        // with the entity write, and the next write would have queued the event again under
        // a different event id.
        // The same event id goes on every copy: a subscriber can tell two deliveries of one
        // event apart from two separate events.
        $sql = 'INSERT INTO webhooks_queue (webhooks_id, event_id, event, body)
            SELECT id, :event_id, :event, :body FROM webhooks
            WHERE enabled = 1
                AND JSON_CONTAINS(events, JSON_QUOTE(:subscribed_event))
                AND (
                    scope = :scope_instance
                    OR (scope = :scope_team AND teams_id = :team)
                    OR (scope = :scope_user AND users_id = :owner)
                )';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':event_id', $payload['event_id']);
        $req->bindValue(':event', $event->value);
        $req->bindValue(':body', json_encode($payload, JSON_THROW_ON_ERROR));
        $req->bindValue(':subscribed_event', $event->value);
        $req->bindValue(':scope_instance', WebhookScope::Instance->value, PDO::PARAM_INT);
        $req->bindValue(':scope_team', WebhookScope::Team->value, PDO::PARAM_INT);
        $req->bindValue(':scope_user', WebhookScope::User->value, PDO::PARAM_INT);
        $req->bindValue(':team', $teamId, PDO::PARAM_INT);
        $req->bindValue(':owner', $ownerId, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->rowCount();
    }

    /**
     * Take ownership of up to $limit due rows and return them with their target.
     *
     * The claim is a two step update/select on a random token instead of a plain select:
     * two overlapping drains would otherwise both pick up the same row and deliver it twice.
     *
     * Rows of an excluded webhook are left where they are rather than claimed and handed
     * back: claiming them would burn an attempt, and releasing them makes them due again at
     * once, so the next round would pick up the same rows and the drain would spin.
     *
     * @param array<int, int> $excluded webhook ids to leave alone
     * @return array<int, array<string, mixed>>
     */
    public function claim(int $limit, array $excluded = array()): array
    {
        $token = bin2hex(random_bytes(16));
        $placeholders = array();
        foreach (array_keys(array_values($excluded)) as $i) {
            $placeholders[] = sprintf(':excluded%d', $i);
        }
        // a disabled webhook receives nothing, including whatever was queued before it was
        // turned off: an admin switching it off expects deliveries to stop, not to drain
        $sql = sprintf(
            'UPDATE webhooks_queue
            SET state = :sending, claim_token = :token, attempts = attempts + 1, next_attempt_at = NOW()
            WHERE state = :queued
                AND next_attempt_at <= NOW()
                AND webhooks_id IN (SELECT id FROM webhooks WHERE enabled = 1)
                %s
            ORDER BY id ASC
            LIMIT :limit',
            empty($placeholders) ? '' : sprintf('AND webhooks_id NOT IN (%s)', implode(', ', $placeholders)),
        );
        $req = $this->Db->prepare($sql);
        $req->bindValue(':sending', WebhookState::Sending->value, PDO::PARAM_INT);
        $req->bindValue(':queued', WebhookState::Queued->value, PDO::PARAM_INT);
        $req->bindValue(':token', $token);
        $req->bindValue(':limit', $limit, PDO::PARAM_INT);
        foreach (array_values($excluded) as $i => $webhookId) {
            $req->bindValue(sprintf(':excluded%d', $i), $webhookId, PDO::PARAM_INT);
        }
        $this->Db->execute($req);

        // enabled is checked again here: a webhook switched off between the two statements
        // would otherwise still be handed to the dispatcher. This narrows the window rather
        // than closing it, since a webhook can also be switched off while a request is in
        // flight, which no amount of coordination can catch.
        $sql = 'SELECT q.id, q.event, q.event_id, q.body, q.attempts, q.claim_token, w.id AS webhook_id, w.scope, w.url, w.secret
            FROM webhooks_queue AS q
            INNER JOIN webhooks AS w ON (w.id = q.webhooks_id)
            WHERE q.claim_token = :token AND w.enabled = 1
            ORDER BY q.id ASC';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':token', $token);
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    /**
     * Every state change carries the token the row was claimed with. A drain that hung long
     * enough for releaseStaleClaims() to hand its row to someone else would otherwise
     * overwrite the newer result on its way out, and could requeue an already delivered row.
     *
     * @return bool false when the claim was lost, meaning another drain owns the row now
     */
    public function markDelivered(int $id, string $token): bool
    {
        $sql = 'UPDATE webhooks_queue
            SET state = :state, delivered_at = NOW(), claim_token = NULL, last_error = NULL
            WHERE id = :id AND claim_token = :token';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':state', WebhookState::Delivered->value, PDO::PARAM_INT);
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $req->bindValue(':token', $token);
        $this->Db->execute($req);
        return $req->rowCount() === 1;
    }

    /**
     * Put a row back in the queue, due again after $delay seconds.
     *
     * @return bool false when the claim was lost
     */
    public function markRetry(int $id, string $token, string $error, int $delay): bool
    {
        $sql = 'UPDATE webhooks_queue
            SET state = :state, claim_token = NULL, last_error = :error,
                next_attempt_at = DATE_ADD(NOW(), INTERVAL :delay SECOND)
            WHERE id = :id AND claim_token = :token';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':state', WebhookState::Queued->value, PDO::PARAM_INT);
        $req->bindValue(':error', $this->truncate($error));
        $req->bindValue(':delay', $delay, PDO::PARAM_INT);
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $req->bindValue(':token', $token);
        $this->Db->execute($req);
        return $req->rowCount() === 1;
    }

    /**
     * @return bool false when the claim was lost
     */
    public function markFailed(int $id, string $token, string $error): bool
    {
        $sql = 'UPDATE webhooks_queue SET state = :state, claim_token = NULL, last_error = :error
            WHERE id = :id AND claim_token = :token';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':state', WebhookState::Failed->value, PDO::PARAM_INT);
        $req->bindValue(':error', $this->truncate($error));
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $req->bindValue(':token', $token);
        $this->Db->execute($req);
        return $req->rowCount() === 1;
    }

    /**
     * Hand back rows that were claimed but never attempted, so they are due again at once
     * instead of waiting out the stale window. The attempt is given back too: nothing was
     * sent, so it should not count against the row's five tries.
     *
     * @param array<int, array<string, mixed>> $rows as returned by claim()
     * @return int number of rows handed back
     */
    public function release(array $rows): int
    {
        $sql = 'UPDATE webhooks_queue
            SET state = :queued, claim_token = NULL, attempts = attempts - 1
            WHERE id = :id AND claim_token = :token';
        $req = $this->Db->prepare($sql);
        $released = 0;
        foreach ($rows as $row) {
            $req->bindValue(':queued', WebhookState::Queued->value, PDO::PARAM_INT);
            $req->bindValue(':id', $row['id'], PDO::PARAM_INT);
            $req->bindValue(':token', (string) $row['claim_token']);
            $this->Db->execute($req);
            $released += $req->rowCount();
        }
        return $released;
    }

    /**
     * Rows left in Sending by a drain that died. Without this they would never be retried.
     */
    public function releaseStaleClaims(): int
    {
        $sql = 'UPDATE webhooks_queue
            SET state = :queued, claim_token = NULL
            WHERE state = :sending AND next_attempt_at < DATE_SUB(NOW(), INTERVAL :minutes MINUTE)';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':queued', WebhookState::Queued->value, PDO::PARAM_INT);
        $req->bindValue(':sending', WebhookState::Sending->value, PDO::PARAM_INT);
        $req->bindValue(':minutes', self::STALE_CLAIM_MINUTES, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->rowCount();
    }

    public function pruneDelivered(): int
    {
        $sql = 'DELETE FROM webhooks_queue
            WHERE (state = :delivered AND delivered_at < DATE_SUB(NOW(), INTERVAL :days DAY))
                OR (state = :queued AND created_at < DATE_SUB(NOW(), INTERVAL :days DAY))';
        $req = $this->Db->prepare($sql);
        $req->bindValue(':delivered', WebhookState::Delivered->value, PDO::PARAM_INT);
        // queued rows this old belong to a webhook that was disabled or is long dead: the
        // longest backoff is an hour, so nothing legitimate waits for days
        $req->bindValue(':queued', WebhookState::Queued->value, PDO::PARAM_INT);
        $req->bindValue(':days', self::KEEP_DELIVERED_DAYS, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $req->rowCount();
    }

    // the column is a TEXT but there is no value in storing a whole html error page
    private function truncate(string $error): string
    {
        return mb_substr($error, 0, 500);
    }
}
