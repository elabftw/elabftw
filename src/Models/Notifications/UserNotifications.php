<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2021 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Models\Notifications;

use Elabftw\Enums\Action;
use Elabftw\Enums\BinaryValue;
use Elabftw\Enums\Notifications;
use Elabftw\Interfaces\QueryParamsInterface;
use Elabftw\Models\AbstractRest;
use Elabftw\Models\Users\Users;
use Elabftw\Traits\SetIdTrait;
use Override;
use PDO;

use function json_decode;
use function sprintf;

/**
 * Notifications for a user
 */
final class UserNotifications extends AbstractRest
{
    use SetIdTrait;

    private int $userid;

    public function __construct(private Users $users, public ?int $id = null)
    {
        parent::__construct();
        $this->userid = $this->users->userData['userid'];
        $this->setId($id);
    }

    #[Override]
    public function readAll(?QueryParamsInterface $queryParams = null): array
    {
        $this->users->isSelfOrExplode();
        $sql = 'SELECT id, category, body, is_ack, created_at, userid
            FROM notifications
            WHERE userid = :userid
                AND ((category != :step_deadline AND category NOT IN (:need_validation, :is_validated, :onboarding_email, :security_key_changed))
                     OR (category = :step_deadline AND DATE_ADD(NOW(), INTERVAL :notif_lead_time MINUTE) >= body->>"$.deadline"))
            ORDER BY created_at DESC
            LIMIT 10';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':step_deadline', Notifications::StepDeadline->value, PDO::PARAM_INT);
        $req->bindValue(':need_validation', Notifications::SelfNeedValidation->value, PDO::PARAM_INT);
        $req->bindValue(':is_validated', Notifications::SelfIsValidated->value, PDO::PARAM_INT);
        $req->bindValue(':security_key_changed', Notifications::SecurityKeyChanged->value, PDO::PARAM_INT);
        $req->bindValue(':onboarding_email', Notifications::OnboardingEmail->value, PDO::PARAM_INT);
        $req->bindValue(':notif_lead_time', StepDeadline::NOTIFLEADTIME, PDO::PARAM_INT);
        $this->Db->execute($req);

        $notifs = $req->fetchAll();
        foreach ($notifs as $key => &$notif) {
            $notif['body'] = json_decode($notif['body'], true, 512, JSON_THROW_ON_ERROR);
            // remove the step deadline web notif if user doesn't want it shown
            if ($this->users->userData['notif_step_deadline'] === 0 && ($notif['category']) === Notifications::StepDeadline->value) {
                unset($notifs[$key]);
            }
        }
        return $notifs;
    }

    #[Override]
    public function readOne(): array
    {
        $this->users->isSelfOrExplode();
        $sql = 'SELECT * FROM notifications WHERE userid = :userid AND id = :id';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $this->Db->execute($req);

        return $this->Db->fetch($req);
    }

    #[Override]
    public function patch(Action $action, array $params): array
    {
        $this->users->isSelfOrExplode();
        $is_ack = BinaryValue::tryFrom((int) $params['is_ack']) ?? BinaryValue::True;
        $sql = 'UPDATE notifications SET is_ack = :is_ack WHERE id = :id AND userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':id', $this->id, PDO::PARAM_INT);
        $req->bindParam(':userid', $this->userid, PDO::PARAM_INT);
        $req->bindValue(':is_ack', $is_ack->value, PDO::PARAM_INT);
        $this->Db->execute($req);
        return $this->readOne();
    }

    #[Override]
    public function getApiPath(): string
    {
        return sprintf('api/v2/users/%d/notifications/', $this->userid);
    }

    /**
     * Delete all notifications for that user
     */
    #[Override]
    public function destroy(bool $recursive = false): bool
    {
        $this->users->isSelfOrExplode();
        $sql = 'DELETE FROM notifications WHERE userid = :userid';
        $req = $this->Db->prepare($sql);
        $req->bindParam(':userid', $this->userid, PDO::PARAM_INT);
        return $this->Db->execute($req);
    }
}
