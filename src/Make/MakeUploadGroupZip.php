<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Make;

use Elabftw\Enums\AccessType;
use Elabftw\Models\UploadGroups;
use Elabftw\Services\Filter;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipStream\ZipStream;
use Override;

use function _;
use function array_filter;
use function array_values;

/**
 * Make a zip archive with all the files of an upload group.
 * A null group id means the Default group: uploads without a group.
 */
final class MakeUploadGroupZip extends AbstractMakeZip
{
    private string $groupTitle;

    public function __construct(protected ZipStream $Zip, private UploadGroups $UploadGroups)
    {
        parent::__construct($Zip);
        $this->UploadGroups->Entity->canOrExplode(AccessType::Read);
        $this->groupTitle = $this->UploadGroups->id === null
            ? _('Default group')
            : (string) $this->UploadGroups->readOne()['title'];
        $this->folder = Filter::forFilesystemTitle($this->groupTitle);
    }

    #[Override]
    public function getFileName(): string
    {
        return $this->folder . $this->extension;
    }

    #[Override]
    public function getStreamZip(): void
    {
        $this->addAttachedFiles($this->getGroupUploads());
        $this->Zip->finish();
    }

    #[Override]
    public function getResponse(): Response
    {
        $fileName = $this->getFileName();
        $Response = new StreamedResponse(fn() => $this->getStreamZip());
        $Response->headers->set('X-Accel-Buffering', 'no');
        $Response->headers->set('Content-Type', $this->getContentType());
        $Response->headers->set('Cache-Control', 'no-store');
        $Response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $fileName,
            Filter::toAsciiSlug($fileName),
        ));
        return $Response;
    }

    private function getGroupUploads(): array
    {
        $groupId = $this->UploadGroups->id;
        return array_values(array_filter(
            // read fresh rather than from entityData: only non-archived, non-deleted files, as displayed by default
            $this->UploadGroups->Entity->Uploads->readAll(),
            fn(array $upload): bool => ($upload['group_id'] === null ? null : (int) $upload['group_id']) === $groupId,
        ));
    }
}
