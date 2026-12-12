<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Elabftw\Migrations;
use Elabftw\Elabftw\SchemaVersionChecker;
use Elabftw\Enums\EmailTarget;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Models\Info;
use Elabftw\Models\Teams;
use Elabftw\Models\Users\UltraAdmin;
use Elabftw\Storage\Memory;
use Elabftw\Traits\TestsUtilsTrait;
use Monolog\Handler\NullHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as Memail;

use function count;
use function htmlspecialchars;
use function nl2br;

class EmailTest extends \PHPUnit\Framework\TestCase
{
    use TestsUtilsTrait;

    private Email $Email;

    private Logger $Logger;

    private SchemaVersionChecker $schemaVersionChecker;

    private Migrations $Migrations;

    protected function setUp(): void
    {
        $this->Logger = new Logger('elabftw');
        // use NullHandler because we don't care about logs here
        $this->Logger->pushHandler(new NullHandler());
        // we don't need to mock it, just give it the required schema as arg
        $this->Migrations = new Migrations(new Memory()->getFs(), useBuildInfo: false);
        $this->schemaVersionChecker = new SchemaVersionChecker(SchemaVersionChecker::REQUIRED_SCHEMA, $this->Migrations);
        $MockMailer = $this->createMock(MailerInterface::class);
        $this->Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com', demoMode: false);
    }

    public function testTestemailSendInDemo(): void
    {
        $Logger = new Logger('elabftw');
        $Logger->pushHandler(new NullHandler());
        $MockMailer = $this->createMock(MailerInterface::class);
        $EmailInDemo = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com', demoMode: true);
        $this->assertSame(0, $EmailInDemo->testemailSend('toto@example.com'));
        // do it a secondtime to go into "stopTrying" mode
        $this->assertSame(0, $EmailInDemo->testemailSend('toto@example.com'));
    }

    public function testTestemailSend(): void
    {
        $this->assertSame(1, $this->Email->testemailSend('toto@example.com'));
    }

    public function testNotConfigured(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        $NotConfiguredEmail = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'notconfigured@example.com');
        $this->assertSame(0, $NotConfiguredEmail->testemailSend('toto@example.com'));
    }

    public function testTransportException(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        $MockMailer->method('send')->willThrowException(new TransportException());
        $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'yep@nope.blah');
        $this->expectException(ImproperActionException::class);
        $Email->testemailSend('toto@example.com');

    }

    public function testPermanentTransportExceptionIsMarkedAsSent(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        $exception = new UnexpectedResponseException('Recipient address rejected', 550);
        $MockMailer->method('send')->willThrowException($exception);
        $Logger = $this->createMock(LoggerInterface::class);
        $Logger->expects($this->once())
            ->method('warning')
            ->with(
                'SMTP permanently rejected email; marking it as sent to prevent retries.',
                array('exception' => $exception),
            );
        $Email = new Email($this->schemaVersionChecker, $MockMailer, $Logger, 'yep@nope.blah');

        $this->assertSame(1, $Email->testemailSend('toto@example.com'));
    }

    public function testMassEmail(): void
    {
        $instanceInfo = new Info()->readAll();
        $Team1 = new Teams(new UltraAdmin(), 1);
        $team1Stats = $Team1->getStats();
        $replyTo = new Address('sender@example.com', 'Sergent Garcia');
        // Note that non-validated users are not active users
        $this->assertTrue($instanceInfo['active_users_count'] >= $this->Email->massEmail(EmailTarget::ActiveUsers, null, '', 'yep', $replyTo, true));
        // not grouped
        $this->assertTrue($instanceInfo['active_users_count'] >= $this->Email->massEmail(EmailTarget::ActiveUsers, null, '', 'yep', $replyTo, false));
        // FIXME this doesn't work and I couldn't figure out why
        //$this->assertEquals($team1Stats['active_users_count'], $this->Email->massEmail(EmailTarget::Team, 1, 'Message to team 1', 'yep', $replyTo, true));
        $this->assertEquals(0, $this->Email->massEmail(EmailTarget::TeamGroup, 1, 'Important message', 'yep', $replyTo, true));
        // TODO make it variable
        //$this->assertEquals(9, $this->Email->massEmail(EmailTarget::Admins, null, 'Important message to admins', 'yep', $replyTo, true));
        $this->assertTrue($this->Email->massEmail(EmailTarget::Admins, null, 'Important message to admins', 'yep', $replyTo, true) > 1);
        $this->assertEquals(1, $this->Email->massEmail(EmailTarget::Sysadmins, null, 'Important message to sysadmins', 'yep', $replyTo, true));
        // legacy behaviour
        $item = $this->getFreshBookableItem(1);
        $this->assertEquals(0, $this->Email->massEmail(EmailTarget::BookableItem, $item->id, 'Oops', 'My cells died', $replyTo, true));
        // new range-based target
        $this->assertIsInt($this->Email->massEmail(EmailTarget::BookableItemRange, 1, 'Oops', 'My cells died', $replyTo, true));
        $this->assertEquals($team1Stats['active_admins_count'], $this->Email->massEmail(EmailTarget::AdminsOfTeam, 1, 'Important message to admins of a team', 'yep', $replyTo, true));
    }

    public function testGetIdsOfRecipientsBookableItemRange(): void
    {
        $rangePast = array('direction' => 'past', 'value' => 7, 'unit' => 'days');
        $rangeFuture = array('direction' => 'future', 'value' => 7, 'unit' => 'days');
        $rangeBoth = array('direction' => 'both', 'value' => 7, 'unit' => 'days');
        $past = Email::getIdsOfRecipients(EmailTarget::BookableItemRange, 1, $rangePast);
        $future = Email::getIdsOfRecipients(EmailTarget::BookableItemRange, 1, $rangeFuture);
        $both = Email::getIdsOfRecipients(EmailTarget::BookableItemRange, 1, $rangeBoth);
        $this->assertGreaterThanOrEqual(0, count($past));
        $this->assertGreaterThanOrEqual(0, count($future));
        $this->assertGreaterThanOrEqual(0, count($both));
    }

    public function testMassEmailButDisabled(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        $replyTo = new Address('sender@example.com', 'Sergent Garcia');
        $NotConfiguredEmail = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'notconfigured@example.com');
        // send it ungrouped
        $this->assertSame(0, $NotConfiguredEmail->massEmail(EmailTarget::ActiveUsers, null, '', 'a', $replyTo, false));
    }

    public function testSendEmail(): void
    {
        $this->assertTrue($this->Email->sendEmail(new Address('a@a.fr', 'blah'), 's', 'b'));
        // with cc
        $this->assertTrue($this->Email->sendEmail(new Address('a@a.fr', 'blah'), 's', 'b', array(new Address('cc@example.com', 'cc'))));
    }

    public function testHtmlToTextPreservesUrlQueryParameters(): void
    {
        $firstUrl = 'https://elabftw.example.com/database.php?mode=view&id=123456';
        $secondUrl = 'https://elabftw.example.com/database.php?mode=view&id=654321';
        $htmlBody = '<p>Read this entry:</p>
            <p>https://elabftw.example.com/database.php?mode=view&amp;id=123456</p>
            <p>Another entry:</p>
            <p>https://elabftw.example.com/database.php?mode=view&amp;id=654321</p>';
        $MockMailer = $this->createMock(MailerInterface::class);
        $MockMailer->expects($this->once())
            ->method('send')
            ->with($this->callback(function (Memail $message) use ($firstUrl, $secondUrl): bool {
                $plainText = $message->getTextBody() ?? '';
                $this->assertStringContainsString($firstUrl, (string) $plainText);
                $this->assertStringContainsString($secondUrl, (string) $plainText);
                return true;
            }));
        $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com');

        $this->assertTrue($Email->sendEmail(new Address('a@a.fr', 'blah'), 's', '', htmlBody: $htmlBody));
    }

    public function testMassEmailPreservesAmpersandsInGroupedAndUngrouped(): void
    {
        $expectedUrl = 'https://elabftw.uni-heidelberg.de/database.php?mode=view&id=15246';
        $expectedSubject = 'R&D update';
        $body = 'Please check this link: https://elabftw.uni-heidelberg.de/database.php?mode=view&amp;id=15246';
        $subject = 'R&amp;D update';

        foreach (array(true, false) as $sendGrouped) {
            $MockMailer = $this->createMock(MailerInterface::class);
            $MockMailer->expects($this->once())
                ->method('send')
                ->with($this->callback(function (Memail $message) use ($expectedUrl, $expectedSubject): bool {
                    $plainText = $message->getTextBody() ?? '';
                    $this->assertSame($expectedSubject, $message->getSubject());
                    $this->assertStringContainsString($expectedUrl, (string) $plainText);
                    $this->assertStringNotContainsString('&amp;', (string) $plainText);
                    return true;
                }));

            $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com');
            $replyTo = new Address('sender@example.com', 'Test Sender');

            $this->assertSame(
                1,
                $Email->massEmail(EmailTarget::Sysadmins, null, $subject, $body, $replyTo, $sendGrouped),
            );
        }
    }

    public function testMassEmailSendsHtmlWithPlainTextFallback(): void
    {
        // html as produced by tinymce
        $body = "<p>Hello <strong>everyone</strong></p>\n<ul>\n<li>first point</li>\n</ul>\n<p>line one<br>line two<br><br>line four</p>";

        foreach (array(true, false) as $sendGrouped) {
            $MockMailer = $this->createMock(MailerInterface::class);
            $MockMailer->expects($this->once())
                ->method('send')
                ->with($this->callback(function (Memail $message): bool {
                    $htmlBody = (string) ($message->getHtmlBody() ?? '');
                    $plainText = (string) ($message->getTextBody() ?? '');
                    // formatting is kept in the html part
                    $this->assertStringContainsString('<strong>everyone</strong>', $htmlBody);
                    $this->assertStringContainsString('<li>first point</li>', $htmlBody);
                    // plain text fallback has the content but no html tags
                    $this->assertStringContainsString('everyone', $plainText);
                    $this->assertStringContainsString('first point', $plainText);
                    $this->assertStringNotContainsString('<strong>', $plainText);
                    // <br> line breaks are kept in the plain text, including consecutive ones
                    $this->assertStringStartsWith("Hello everyone\nfirst point\nline one\nline two\n\nline four", $plainText);
                    return true;
                }));

            $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com');
            $replyTo = new Address('sender@example.com', 'Test Sender');

            $this->assertSame(
                1,
                $Email->massEmail(EmailTarget::Sysadmins, null, 'Rich text', $body, $replyTo, $sendGrouped),
            );
        }
    }

    public function testMassEmailPlainTextKeepsBlankLinesFromTextarea(): void
    {
        // team emails come from a textarea and are converted with nl2br(htmlspecialchars())
        $body = nl2br(htmlspecialchars("one\n\ntwo\r\nthree"));

        foreach (array(true, false) as $sendGrouped) {
            $MockMailer = $this->createMock(MailerInterface::class);
            $MockMailer->expects($this->once())
                ->method('send')
                ->with($this->callback(function (Memail $message): bool {
                    $this->assertStringStartsWith("one\n\ntwo\nthree", (string) ($message->getTextBody() ?? ''));
                    return true;
                }));

            $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'toto@yopmail.com');
            $replyTo = new Address('sender@example.com', 'Test Sender');

            $this->assertSame(
                1,
                $Email->massEmail(EmailTarget::Sysadmins, null, 'Blank lines', $body, $replyTo, $sendGrouped),
            );
        }
    }

    public function testNotifySysadminsTsBalance(): void
    {
        $this->assertTrue($this->Email->notifySysadminsTsBalance(12));
    }

    public function testInvalidSchema(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        // incorrect schema version
        $schemaVersionChecker = new SchemaVersionChecker(SchemaVersionChecker::REQUIRED_SCHEMA - 9000, $this->Migrations);
        $Email = new Email($schemaVersionChecker, $MockMailer, $this->Logger, 'yep@nope.blah');
        $this->assertFalse($Email->sendEmail(new Address('a@a.fr', 'b'), 's', 'b'));
    }

    public function testMailerExceptionThrowing(): void
    {
        $MockMailer = $this->createMock(MailerInterface::class);
        $MockMailer->method('send')->willThrowException(new TransportException('nope'));
        $replyTo = new Address('sender@example.com', 'Sergent Garcia');
        $Email = new Email($this->schemaVersionChecker, $MockMailer, $this->Logger, 'yep@nope.blah');
        $this->expectException(ImproperActionException::class);
        $Email->massEmail(EmailTarget::ActiveUsers, null, '', 'a', $replyTo, true);
    }
}
