<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Models;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\Notifications;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Notifications\StepDeadline;
use Elabftw\Models\Users\AuthenticatedUser;
use Elabftw\Params\OrderingParams;
use Elabftw\Traits\TestsUtilsTrait;
use PDO;

use function array_column;
use function count;
use function str_repeat;
use function json_decode;

class StepsTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Db $Db;

    private Experiments $Experiments;

    private Templates $Templates;

    private Steps $Steps;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Experiments = $this->getFreshExperiment();
        $this->Templates = $this->getFreshTemplate();
        $this->Steps = new Steps($this->Experiments);
    }

    public function testCreateAndFinish(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'do this'));
        $this->assertIsInt($id);
        $this->Steps->setId($id);
        $step = $this->Steps->patch(Action::Finish, array());
        $this->assertEquals(1, $step['finished']);
    }

    public function testReadAll(): void
    {
        $this->assertIsArray($this->Steps->readAll());
    }

    public function testReadOne(): void
    {
        $body = 'do this';
        $id = $this->Steps->postAction(Action::Create, array('body' => $body));
        $this->assertIsInt($id);
        $this->Steps->setId($id);
        $result = $this->Steps->readOne();
        $this->assertEquals($result['body'], $body);
    }

    public function testCreateAndUpdatePreserveUnicodeStepBody(): void
    {
        $body = str_repeat("か\u{3099}", 1000) . ' ' . str_repeat('👩🏽‍🔬', 300);
        $id = $this->Steps->postAction(Action::Create, array('body' => $body));
        $this->Steps->setId($id);
        $this->assertSame($body, $this->Steps->readOne()['body']);
        $step = $this->Steps->patch(Action::Update, array('body' => $body));
        $this->assertSame($body, $step['body']);
    }

    public function testCreateAndUpdateAtTextByteLimit(): void
    {
        $body = str_repeat('🧪', 16383) . 'end';
        $id = $this->Steps->postAction(Action::Create, array('body' => $body));
        $this->Steps->setId($id);
        $this->assertSame($body, $this->Steps->readOne()['body']);

        $body = str_repeat('A', 65535);
        $step = $this->Steps->patch(Action::Update, array('body' => $body));
        $this->assertSame($body, $step['body']);
    }

    public function testCannotCreateStepOverTextByteLimit(): void
    {
        $steps = $this->Steps->readAll();
        try {
            $this->Steps->postAction(Action::Create, array('body' => str_repeat('🧪', 16384)));
            $this->fail('An oversized step was created.');
        } catch (ImproperActionException) {
            $this->assertSame($steps, $this->Steps->readAll());
        }
    }

    public function testCannotUpdateStepOverTextByteLimit(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'Original body'));
        $this->Steps->setId($id);
        try {
            $this->Steps->patch(Action::Update, array('body' => str_repeat('🧪', 16384)));
            $this->fail('An oversized step body was saved.');
        } catch (ImproperActionException) {
            $this->assertSame('Original body', $this->Steps->readOne()['body']);
        }
    }

    public function testCannotReadOneFromAnotherExperiment(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'do this'));
        $OtherExperiments = $this->getFreshExperiment();
        $OtherSteps = new Steps($OtherExperiments);
        $OtherSteps->setId($id);
        $this->expectException(ResourceNotFoundException::class);
        $OtherSteps->readOne();
    }

    public function testUpdate(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'some step'));
        $Steps = new Steps($this->Experiments, $id);
        $step = $Steps->patch(Action::Update, array('body' => 'updated step body'));
        $this->assertEquals('updated step body', $step['body']);
        // update deadline
        $Steps->patch(Action::Update, array('deadline' => '2022-03-23 13:37:00'));
        $Steps->patch(Action::Notif, array());
        // update finish time_time
        $Steps->patch(Action::Update, array('finished_time' => '2022-03-23 13:37:00'));
    }

    public function testDeadlineNotificationIsRescheduled(): void
    {
        foreach (array($this->Experiments, $this->getFreshItem()) as $Entity) {
            $Steps = new Steps($Entity);
            $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
            $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
            $Steps->patch(Action::Notif, array());
            $before = $this->readDeadlineNotifications($Steps)[0];

            // Moving the deadline both earlier and later must rearm a sent reminder.
            foreach (array('2030-06-10 12:00:00', '2030-06-10 16:00:00') as $deadline) {
                $this->markNotificationSent((int) $before['id']);
                $step = $Steps->patch(Action::Update, array('deadline' => $deadline));
                $notifications = $this->readDeadlineNotifications($Steps);
                $this->assertCount(1, $notifications);
                $notification = $notifications[0];
                $this->assertSame($before['id'], $notification['id']);
                $this->assertSame($before['userid'], $notification['userid']);
                $this->assertSame($before['send_email'], $notification['send_email']);
                $body = json_decode($before['body'], true, 512, JSON_THROW_ON_ERROR);
                $body['deadline'] = $step['deadline'];
                $this->assertSame($body, json_decode($notification['body'], true, 512, JSON_THROW_ON_ERROR));
                $this->assertSame(0, (int) $notification['email_sent']);
                $this->assertNull($notification['email_sent_at']);
                $this->assertSame(1 - (int) $Entity->Users->userData['notif_step_deadline'], (int) $notification['is_ack']);
                $this->assertSame(1, (int) $step['deadline_notif']);
            }
        }
    }

    public function testUnchangedDeadlineDoesNotRearmNotification(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
        $Steps->patch(Action::Notif, array());
        $this->markNotificationSent((int) $this->readDeadlineNotifications($Steps)[0]['id']);
        $before = $this->readDeadlineNotifications($Steps);

        $Steps->patch(Action::Update, array('body' => 'updated body'));
        $this->assertSame($before, $this->readDeadlineNotifications($Steps));
        // datetime-local values are normalized by MySQL before comparing deadlines.
        $Steps->patch(Action::Update, array('deadline' => '2030-06-10T14:00'));
        $this->assertSame($before, $this->readDeadlineNotifications($Steps));
    }

    public function testUpdatingDeadlineDoesNotEnableNotification(): void
    {
        foreach (array($this->Experiments, $this->getFreshItem()) as $Entity) {
            $Steps = new Steps($Entity);
            $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
            $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
            $step = $Steps->patch(Action::Update, array('deadline' => '2030-06-10 16:00:00'));
            $this->assertSame(0, (int) $step['deadline_notif']);
            $this->assertSame(array(), $this->readDeadlineNotifications($Steps));

            $Steps->patch(Action::Notif, array());
            $Steps->patch(Action::NotifDestroy, array());
            $step = $Steps->patch(Action::Update, array('deadline' => '2030-06-10 18:00:00'));
            $this->assertSame(0, (int) $step['deadline_notif']);
            $this->assertSame(array(), $this->readDeadlineNotifications($Steps));
        }
    }

    public function testClearingDeadlineRemovesNotification(): void
    {
        foreach (array($this->Experiments, $this->getFreshItem()) as $Entity) {
            $Steps = new Steps($Entity);
            $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
            foreach (array(null, '') as $deadline) {
                $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
                $Steps->patch(Action::Notif, array());
                $this->assertCount(1, $this->readDeadlineNotifications($Steps));
                $step = $Steps->patch(Action::Update, array('deadline' => $deadline));
                $this->assertNull($step['deadline']);
                $this->assertSame(0, (int) $step['deadline_notif']);
                $this->assertSame(array(), $this->readDeadlineNotifications($Steps));
            }
        }
    }

    public function testDeadlineWithExplicitReminder(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $params = array('deadline_notif' => 1, 'deadline' => '2030-06-10 14:00:23');
        $Steps->patch(Action::Update, $params);
        $before = $this->readDeadlineNotifications($Steps);
        $this->assertCount(1, $before);
        $step = $Steps->patch(Action::Update, $params);
        $this->assertSame(1, $step['deadline_notif']);
        $this->assertSame($before, $this->readDeadlineNotifications($Steps));

        $params['deadline_notif'] = 0;
        $step = $Steps->patch(Action::Update, $params);
        $this->assertSame($params['deadline'], $step['deadline']);
        $this->assertSame(0, $step['deadline_notif']);
        $this->assertSame(array(), $this->readDeadlineNotifications($Steps));
    }

    public function testInvalidReminderRollsBackDeadline(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $before = $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00', 'deadline_notif' => 1));
        $notifications = $this->readDeadlineNotifications($Steps);
        try {
            $Steps->patch(Action::Update, array('deadline' => null, 'deadline_notif' => 1));
            $this->fail('A reminder without a deadline must be rejected.');
        } catch (ImproperActionException) {
            $this->assertSame($before, $Steps->readOne());
            $this->assertSame($notifications, $this->readDeadlineNotifications($Steps));
        }
    }

    public function testToggleNotif(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
        $step = $Steps->patch(Action::Notif, array());
        $this->assertSame(1, (int) $step['deadline_notif']);
        $this->assertCount(1, $this->readDeadlineNotifications($Steps));
        // second call toggles it off
        $step = $Steps->patch(Action::Notif, array());
        $this->assertSame(0, (int) $step['deadline_notif']);
        $this->assertSame(array(), $this->readDeadlineNotifications($Steps));
    }

    public function testToggleNotifWithLeftoverNotification(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
        $leftover = new StepDeadline(
            $this->Experiments->Users,
            $Steps->id,
            $this->Experiments->id,
            EntityType::Experiments->toPage(),
            '2020-01-01 00:00:00',
        );
        $leftover->create();
        $step = $Steps->patch(Action::Notif, array());
        $this->assertSame(1, (int) $step['deadline_notif']);
        $notifications = $this->readDeadlineNotifications($Steps);
        $this->assertCount(1, $notifications);
        $this->assertSame('2030-06-10 14:00:00', json_decode($notifications[0]['body'], true, 512, JSON_THROW_ON_ERROR)['deadline']);
    }

    public function testToggleNotifWithoutDeadline(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'no deadline step')));
        $this->expectException(ImproperActionException::class);
        $Steps->patch(Action::Notif, array());
    }

    public function testDeadlineUpdateKeepsRecipientAndIgnoresOtherEntityTypes(): void
    {
        $Steps = $this->Steps;
        $Steps->setId($Steps->postAction(Action::Create, array('body' => 'deadline step')));
        $Steps->patch(Action::Update, array('deadline' => '2030-06-10 14:00:00'));
        $Steps->patch(Action::Notif, array());
        $before = $this->readDeadlineNotifications($Steps)[0];
        $otherNotification = new StepDeadline(
            $this->Experiments->Users,
            $Steps->id,
            $this->Experiments->id,
            EntityType::Items->toPage(),
            '2030-06-10 14:00:00',
        );
        $otherId = $otherNotification->create();
        try {
            // Another user with write access can edit the deadline without taking over the reminder.
            $editor = $this->getUserInTeam(1);
            $this->assertNotSame($this->Experiments->Users->userid, $editor->userid);
            $editedEntity = new Experiments($editor, $this->Experiments->id, bypassReadPermission: true, bypassWritePermission: true);
            new Steps($editedEntity, $Steps->id)->patch(Action::Update, array('deadline' => '2030-06-10 16:00:00'));
            $after = $this->readDeadlineNotifications($Steps)[0];
            $this->assertSame($before['id'], $after['id']);
            $this->assertSame($before['userid'], $after['userid']);
            $this->assertSame('2030-06-10 16:00:00', json_decode($after['body'], true, 512, JSON_THROW_ON_ERROR)['deadline']);
            $req = $this->Db->prepare('SELECT body FROM notifications WHERE id = :id');
            $req->bindValue(':id', $otherId, PDO::PARAM_INT);
            $this->Db->execute($req);
            $this->assertSame('2030-06-10 14:00:00', json_decode($this->Db->fetch($req)['body'], true, 512, JSON_THROW_ON_ERROR)['deadline']);
        } finally {
            $otherNotification->destroy();
        }
    }

    public function testUpdateOrdering(): void
    {
        $first = $this->Steps->postAction(Action::Create, array('body' => 'first'));
        $second = $this->Steps->postAction(Action::Create, array('body' => 'second'));
        $changelogCount = count((new Changelog($this->Experiments))->readAll());

        $this->Steps->updateOrdering(new OrderingParams(array(
            'table' => 'experiments_steps',
            'ordering' => array('step_' . $second, 'step_' . $first),
        )));

        $steps = $this->Steps->readAll();
        $this->assertSame($second, (int) $steps[0]['id']);
        $this->assertSame($first, (int) $steps[1]['id']);
        $this->assertCount($changelogCount + 1, (new Changelog($this->Experiments))->readAll());
    }

    public function testCannotReorderStepFromAnotherExperiment(): void
    {
        $victimStep = $this->Steps->postAction(Action::Create, array('body' => 'victim'));
        $otherSteps = new Steps($this->getFreshExperiment());
        $params = new OrderingParams(array(
            'table' => 'experiments_steps',
            'ordering' => array('step_' . $victimStep),
        ));

        try {
            $otherSteps->updateOrdering($params);
            $this->fail('A step from another experiment was reordered.');
        } catch (ImproperActionException) {
            $this->assertSame($victimStep, (int) $this->Steps->readAll()[0]['id']);
        }
    }

    public function testCannotReorderPrivateExperimentFromAnotherTeam(): void
    {
        $victimExperiment = $this->getFreshExperimentWithGivenUser(new AuthenticatedUser(2, 1));
        $victimSteps = new Steps($victimExperiment);
        $first = $victimSteps->postAction(Action::Create, array('body' => 'first'));
        $second = $victimSteps->postAction(Action::Create, array('body' => 'second'));
        $attacker = $this->getUserInTeam(2);
        $params = new OrderingParams(array(
            'table' => 'experiments_steps',
            'ordering' => array('step_' . $second, 'step_' . $first),
        ));

        try {
            $attackerSteps = new Steps(new Experiments($attacker, $victimExperiment->id));
            $attackerSteps->updateOrdering($params);
            $this->fail('A user from another team reordered private experiment steps.');
        } catch (ForbiddenException) {
            $steps = $victimSteps->readAll();
            $this->assertSame($first, (int) $steps[0]['id']);
            $this->assertSame($second, (int) $steps[1]['id']);
        }
    }

    public function testCannotReorderImmutableExperimentStep(): void
    {
        $first = $this->copyImmutableStep($this->Templates, $this->Experiments)->readOne()['id'];
        $second = $this->Steps->postAction(Action::Create, array('body' => 'second'));
        $params = new OrderingParams(array(
            'table' => 'experiments_steps',
            'ordering' => array('step_' . $second, 'step_' . $first),
        ));

        try {
            $this->Steps->updateOrdering($params);
            $this->fail('Immutable experiment steps were reordered.');
        } catch (ImproperActionException) {
            $steps = $this->Steps->readAll();
            $this->assertSame($first, (int) $steps[0]['id']);
            $this->assertSame($second, (int) $steps[1]['id']);
        }
    }

    public function testCannotPatchImmutabilityFromExperiment(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'some random step'));
        $Steps = new Steps($this->Experiments, $id);
        $this->expectException(ImproperActionException::class);
        $Steps->patch(Action::Update, array('is_immutable' => '1'));
    }

    public function testBatchPatchImmutableStepsOnTemplates(): void
    {
        foreach (array($this->Templates, $this->getFreshItemType()) as $Template) {
            $Steps = new Steps($Template);
            $Steps->postAction(Action::Create, array('body' => 'step1'));
            $Steps->postAction(Action::Create, array('body' => 'step2'));
            $Steps->patch(Action::ForceLock, array());
            $this->assertSame(array(1, 1), array_column($Steps->readAll(), 'is_immutable'));
            $Steps->patch(Action::ForceUnlock, array());
            $this->assertSame(array(0, 0), array_column($Steps->readAll(), 'is_immutable'));
        }
    }

    public function testCannotBatchChangeImmutabilityOnEntries(): void
    {
        foreach (array($this->Experiments, $this->getFreshItem()) as $Entity) {
            $Steps = new Steps($Entity);
            $Template = $Entity instanceof Experiments ? $this->Templates : $this->getFreshItemType();
            $this->copyImmutableStep($Template, $Entity);
            $Steps->postAction(Action::Create, array('body' => 'editable'));
            foreach (array(Action::ForceLock, Action::ForceUnlock) as $action) {
                try {
                    $Steps->patch($action, array());
                    $this->fail('Changed step immutability on an entry.');
                } catch (ImproperActionException) {
                    $this->assertSame(array(1, 0), array_column($Steps->readAll(), 'is_immutable'));
                }
            }
        }
    }

    public function testCannotDeleteImmutableStepFromExperiment(): void
    {
        $Step = $this->copyImmutableStep($this->Templates, $this->Experiments);
        $this->expectException(ImproperActionException::class);
        $Step->destroy();
    }

    public function testCannotDeleteImmutableStepFromResource(): void
    {
        $Step = $this->copyImmutableStep($this->getFreshItemType(), $this->getFreshItem());
        $this->expectException(ImproperActionException::class);
        $Step->destroy();
    }

    public function testCannotPatchImmutableStepsFromExperiment(): void
    {
        $Step = $this->copyImmutableStep($this->Templates, $this->Experiments);
        $this->expectException(ImproperActionException::class);
        $Step->patch(Action::Update, array('body' => 'updated body'));
    }

    public function testImmutableDoesNotBlockUpdateOnTemplates(): void
    {
        $id = new Steps($this->Templates)->postAction(Action::Create, array('body' => 'some immutable template step'));
        $Steps = new Steps($this->Templates, $id);
        // template can set immutable
        $Steps->patch(Action::Update, array('is_immutable' => '1'));
        // template can patch the steps
        $step = $Steps->patch(Action::Update, array('body' => 'updated on template'));
        $this->assertEquals('updated on template', $step['body']);
        $this->assertTrue($Steps->destroy());
    }

    public function testDestroy(): void
    {
        $id = $this->Steps->postAction(Action::Create, array('body' => 'editable'));
        $this->assertTrue(new Steps($this->Experiments, $id)->destroy());
        $this->assertSame(array(), $this->Steps->readAll());
    }

    private function copyImmutableStep(Templates|ItemsTypes $Template, Experiments|Items $Entry): Steps
    {
        $Steps = new Steps($Template);
        $id = $Steps->postAction(Action::Create, array('body' => 'locked from template'));
        new Steps($Template, $id)->patch(Action::Update, array('is_immutable' => '1'));
        $map = $Steps->duplicate($Entry, $Template->id, $Entry->id);
        $Step = new Steps($Entry, $map[$id]);
        $this->assertSame(1, $Step->readOne()['is_immutable']);
        return $Step;
    }

    private function readDeadlineNotifications(Steps $Steps): array
    {
        $req = $this->Db->prepare('SELECT * FROM notifications WHERE category = :category
            AND body->"$.step_id" = :step_id AND body->"$.entity_page" = :entity_page');
        $req->bindValue(':category', Notifications::StepDeadline->value, PDO::PARAM_INT);
        $req->bindValue(':step_id', $Steps->id, PDO::PARAM_INT);
        $req->bindValue(':entity_page', $Steps->Entity->entityType->toPage());
        $this->Db->execute($req);
        return $req->fetchAll();
    }

    private function markNotificationSent(int $id): void
    {
        $req = $this->Db->prepare('UPDATE notifications SET email_sent = 1, email_sent_at = "2030-06-10 13:30:00", is_ack = 1 WHERE id = :id');
        $req->bindValue(':id', $id, PDO::PARAM_INT);
        $this->Db->execute($req);
    }
}
