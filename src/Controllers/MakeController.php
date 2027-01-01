<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Controllers;

use Elabftw\AuditEvent\Export;
use Elabftw\Elabftw\App;
use Elabftw\Enums\CjkFont;
use Elabftw\Enums\Classification;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\ExportFormat;
use Elabftw\Enums\ReportScopes;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ImproperActionException;
use Elabftw\Interfaces\MpdfProviderInterface;
use Elabftw\Interfaces\ZipMakerInterface;
use Elabftw\Make\MakeCsv;
use Elabftw\Make\MakeEln;
use Elabftw\Make\MakeElnHtml;
use Elabftw\Make\MakeJson;
use Elabftw\Make\MakeFullJson;
use Elabftw\Make\MakeMultiPdf;
use Elabftw\Make\MakePdf;
use Elabftw\Make\MakeProcurementRequestsCsv;
use Elabftw\Make\MakeQrPdf;
use Elabftw\Make\MakeQrPng;
use Elabftw\Make\MakeQrSvg;
use Elabftw\Make\MakeSchedulerReport;
use Elabftw\Make\MakeStreamZip;
use Elabftw\Make\ReportsHandler;
use Elabftw\Models\AuditLogs;
use Elabftw\Models\Items;
use Elabftw\Models\ProcurementRequests;
use Elabftw\Models\Scheduler;
use Elabftw\Models\Teams;
use Elabftw\Models\Users\AnonymousUser;
use Elabftw\Services\Filter;
use Elabftw\Services\MpdfProvider;
use Elabftw\Services\MpdfQrProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use DateTimeImmutable;
use Elabftw\Factories\CompoundsFactory;
use Elabftw\Models\Instance2Rors;
use Elabftw\Models\Teams2Rors;
use Elabftw\Models\Users2Rors;
use ValueError;
use ZipStream\ZipStream;
use Override;

use function array_map;
use function count;
use function explode;
use function sprintf;
use function str_starts_with;

/**
 * Create zip, csv, pdf or report
 */
final class MakeController extends AbstractController
{
    private const int AUDIT_THRESHOLD = 12;

    private bool $pdfa = false;

    // @var array<AbstractEntity>
    private array $entityArr = array();

    #[Override]
    public function getResponse(): Response
    {
        $this->populateSlugs();
        $format = ExportFormat::Json;
        try {
            $format = ExportFormat::from($this->Request->query->getAlpha('format'));
        } catch (ValueError) {
        }
        switch ($format) {
            case ExportFormat::Csv:
                if (str_starts_with($this->Request->getPathInfo(), '/api/v2/teams/current/procurement_requests')) {
                    $ProcurementRequests = new ProcurementRequests(new Teams($this->requester), 1);
                    return new MakeProcurementRequestsCsv($ProcurementRequests)->getResponse();
                }
                if (str_starts_with($this->Request->getPathInfo(), '/api/v2/reports')) {
                    return new ReportsHandler($this->requester)->getResponse(
                        ReportScopes::tryFrom($this->Request->query->getString('scope')) ??
                                throw new ImproperActionException(sprintf('Invalid scope query parameter. Possible values are: %s.', ReportScopes::toCsList())),
                        $this->Request->query,
                    );
                }
                return new MakeCsv($this->entityArr)->getResponse();

            case ExportFormat::Eln:
                return $this->makeStreamZip(new MakeEln(
                    App::getDefaultLogger(),
                    $this->getZipStreamLib(),
                    $this->requester,
                    $this->entityArr,
                    new Instance2Rors(),
                    new Teams2Rors($this->requester->getTeam(), false),
                    new Users2Rors($this->requester->getUserid(), false),
                    CompoundsFactory::getCompounds($this->requester),
                    includeLinkedEntities: $this->shouldIncludeLinkedEntities(),
                    includeChangelog: $this->shouldIncludeChangelog(),
                    includePermissions: $this->Request->query->getBoolean('permissions'),
                ));

            case ExportFormat::ElnHtml:
                return new MakeElnHtml(
                    App::getDefaultLogger(),
                    $this->getZipStreamLib(),
                    $this->requester,
                    $this->entityArr,
                    new Instance2Rors(),
                    new Teams2Rors($this->requester->getTeam(), false),
                    new Users2Rors($this->requester->getUserid(), false),
                    CompoundsFactory::getCompounds($this->requester),
                )->getResponse();

            case ExportFormat::Json:
                $includeChangelog = $this->shouldIncludeChangelog();
                $Maker = $this->Request->query->getBoolean('fulljson')
                  ? new MakeFullJson($this->entityArr, $includeChangelog)
                  : new MakeJson($this->entityArr, $includeChangelog);
                return $Maker->getResponse();

            case ExportFormat::PdfA:
                $this->pdfa = true;
                // no break
            case ExportFormat::Pdf:
                return $this->makePdf();

            case ExportFormat::QrPdf:
                return (new MakeQrPdf($this->getMpdfProvider(), $this->requester, $this->entityArr))->getResponse();

            case ExportFormat::QrPng:
            case ExportFormat::QrSvg:
                $withTitle = true;
                // this is needed or omitting the query param will result in false, but we want the default to be with the title
                if ($this->Request->query->has('withTitle')) {
                    $withTitle = $this->Request->query->getBoolean('withTitle');
                }
                // only works for 1 entry
                if (count($this->entityArr) !== 1) {
                    throw new ImproperActionException(sprintf('QR %s format is only suitable for one ID.', $format === ExportFormat::QrSvg ? 'SVG' : 'PNG'));
                }
                if ($format === ExportFormat::QrSvg) {
                    return new MakeQrSvg(
                        $this->entityArr[0],
                        Filter::intFromBag($this->Request->query, 'size'),
                        $withTitle,
                        Filter::intFromBag($this->Request->query, 'titleLines'),
                        Filter::intFromBag($this->Request->query, 'titleChars'),
                        Filter::intFromBag($this->Request->query, 'titleFontSize'),
                    )->getResponse();
                }
                return (new MakeQrPng(
                    new MpdfQrProvider(),
                    $this->entityArr[0],
                    Filter::intFromBag($this->Request->query, 'size'),
                    $withTitle,
                    Filter::intFromBag($this->Request->query, 'titleLines'),
                    Filter::intFromBag($this->Request->query, 'titleChars'),
                ))->getResponse();

            case ExportFormat::SchedulerReport:
                return $this->makeSchedulerReport();

            case ExportFormat::ZipA:
                $this->pdfa = true;
                // no break
            case ExportFormat::Zip:
                return $this->makeZip();

            default:
                throw new ImproperActionException('Bad make format value');
        }
    }

    private function shouldIncludeChangelog(bool $default = false): bool
    {
        if ($this->Request->query->has('changelog')) {
            return $this->Request->query->getBoolean('changelog');
        }
        return $default;
    }

    /**
     * The CJK font requested for PDF exports, or null to let it follow the language of the user
     */
    private function getCjkFont(): ?CjkFont
    {
        $param = $this->Request->query->getString('cjk_font');
        return $param === '' ? null : CjkFont::fromParam($param);
    }

    private function shouldIncludeLinkedEntities(): bool
    {
        return $this->Request->query->getBoolean('links');
    }

    private function populateSlugs(): void
    {
        try {
            $entityType = EntityType::from($this->Request->query->getString('type'));
        } catch (ValueError) {
            return;
        }
        $idArr = array();
        // generate the id array
        if ($this->Request->query->has('category')) {
            $entity = $entityType->toInstance($this->requester);
            $idArr = $entity->getIdFromCategory(Filter::intFromBag($this->Request->query, 'category'));
        } elseif ($this->Request->query->has('owner')) {
            // only admin can export a user, or it is ourself
            if (!$this->requester->isAdminOf(Filter::intFromBag($this->Request->query, 'owner'))) {
                throw new ForbiddenException('User tried to export another user but is not admin.');
            }
            $targetUserid = Filter::intFromBag($this->Request->query, 'owner');
            $entity = $entityType->toInstance($this->requester);
            $idArr = $entity->getIdFromUser($targetUserid);
        } elseif ($this->Request->query->has('id')) {
            $idArr = array_map(
                fn(string $id): int => (int) $id,
                explode('+', $this->Request->query->getString('id')),
            );
        }
        foreach ($idArr as $id) {
            try {
                $this->entityArr[] = $entityType->toInstance($this->requester, $id);
            } catch (ForbiddenException) {
                continue;
            }
        }

        // generate audit log event if exporting more than $threshold entries
        $count = count($this->entityArr);
        if ($count > self::AUDIT_THRESHOLD) {
            AuditLogs::create(new Export($this->requester->getUserid(), $count));
        }
    }

    private function getZipStreamLib(): ZipStream
    {
        return new ZipStream(sendHttpHeaders: false);
    }

    private function makePdf(): Response
    {
        $log = App::getDefaultLogger();
        $instance2Rors = new Instance2Rors();
        $teams2Rors = new Teams2Rors($this->requester->getTeam());
        $users2Rors = new Users2Rors($this->requester->getUserid());
        $classification = Classification::tryFrom(Filter::intFromBag($this->Request->query, 'classification', Classification::None->value)) ?? Classification::None;
        if (count($this->entityArr) === 1) {
            return (new MakePdf($log, $this->getMpdfProvider(), $this->requester, $this->entityArr, $instance2Rors, $teams2Rors, $users2Rors, $this->shouldIncludeChangelog($this->pdfa), $this->shouldIncludeLinkedEntities(), $classification, $this->getCjkFont()))->getResponse();
        }
        return (new MakeMultiPdf($log, $this->getMpdfProvider(), $this->requester, $this->entityArr, $instance2Rors, $teams2Rors, $users2Rors, $this->shouldIncludeChangelog(), $this->shouldIncludeLinkedEntities(), $classification, $this->getCjkFont()))->getResponse();
    }

    private function makeSchedulerReport(): Response
    {
        // bookings are internal team data: the scheduler is not available to anonymous visitors
        if ($this->requester instanceof AnonymousUser) {
            throw new ForbiddenException();
        }
        $defaultStart = '2018-12-23T00:00:00+01:00';
        $defaultEnd = '2119-12-23T00:00:00+01:00';

        // add one day to include the end date selected, because picker will have time 00:00
        $queryEndDate = ($this->Request->query->getString('end'))
            ? new DateTimeImmutable($this->Request->query->getString('end'))->modify('+1 day')->format(DateTimeImmutable::ATOM)
            : $defaultEnd;

        $Scheduler = new Scheduler(
            new Items($this->requester),
            null,
            $this->Request->query->getString('start', $defaultStart),
            $queryEndDate
        );
        $queryParams = $Scheduler->getQueryParams($this->Request->query);
        return new MakeSchedulerReport($Scheduler, $queryParams)->getResponse();
    }

    private function makeZip(): Response
    {
        $classification = Classification::tryFrom(Filter::intFromBag($this->Request->query, 'classification', Classification::None->value)) ?? Classification::None;
        return $this->makeStreamZip(new MakeStreamZip(
            $this->getZipStreamLib(),
            $this->requester,
            $this->entityArr,
            $this->pdfa,
            $this->shouldIncludeChangelog(),
            $this->Request->query->getBoolean('json'),
            $classification,
            $this->getCjkFont(),
        ));
    }

    private function makeStreamZip(ZipMakerInterface $Maker): Response
    {
        $Response = new StreamedResponse();
        $Response->headers->set('X-Accel-Buffering', 'no');
        $Response->headers->set('Content-Type', $Maker->getContentType());
        $Response->headers->set('Cache-Control', 'no-store');
        $contentDisposition = $Response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $Maker->getFileName(), 'elabftw-export.zip');
        $Response->headers->set('Content-Disposition', $contentDisposition);
        $Response->setCallback(function () use ($Maker) {
            $Maker->getStreamZip();
        });
        return $Response;
    }

    private function getMpdfProvider(): MpdfProviderInterface
    {
        $userData = $this->requester->userData;
        return new MpdfProvider(
            $userData['fullname'],
            $userData['pdf_format'],
            $this->pdfa,
        );
    }
}
