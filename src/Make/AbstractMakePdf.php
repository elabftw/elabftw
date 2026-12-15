<?php

/**
 * @package   Elabftw\Elabftw
 * @author    Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2022 Nicolas CARPi
 * @license   https://www.gnu.org/licenses/agpl-3.0.html AGPL-3.0
 * @see       https://www.elabftw.net Official website
 */

declare(strict_types=1);

namespace Elabftw\Make;

use Elabftw\Interfaces\MpdfProviderInterface;
use Elabftw\Interfaces\PdfMakerInterface;
use Elabftw\Elabftw\FsTools;
use Elabftw\Enums\CjkFont;
use Elabftw\Enums\Classification;
use Elabftw\Enums\Language;
use Mpdf\Mpdf;
use Override;

use function dirname;

/**
 * Mother class of the Make*Pdf services
 */
abstract class AbstractMakePdf extends AbstractMake implements PdfMakerInterface
{
    protected Mpdf $mpdf;

    // switch to disable notifications from within class
    // if notifications are handled by calling class
    protected bool $notifications = true;

    protected string $contentType = 'application/pdf';

    public function __construct(
        MpdfProviderInterface $mpdfProvider,
        protected bool $includeChangelog = false,
        protected bool $includeLinkedEntities = true,
        protected Classification $classification = Classification::None,
    ) {
        parent::__construct();
        $this->mpdf = $mpdfProvider->getInstance();
    }

    #[Override]
    public function setNotifications(bool $state): void
    {
        $this->notifications = $state;
    }

    /**
     * Let characters missing from the current font fall back on other fonts, and use the requested CJK font,
     * or else the one matching the language of the user, if any
     * Returns the font family to use in the templates, or null when no CJK font is used
     */
    protected function setCjkFont(string $lang, ?CjkFont $requestedFont = null): ?string
    {
        // substitution is enabled for all languages so CJK text never shows as empty boxes,
        // for instance with a japanese text written by a user with the interface in english:
        // mpdf's default backup fonts end with sun-exta, which covers kanji, kana and hangul
        $this->mpdf->useSubstitutions = true;
        $this->mpdf->backupSIPFont = 'sun-extb';
        $font = $requestedFont ?? CjkFont::fromLanguage(Language::tryFrom($lang) ?? Language::EnglishGB);
        if ($font === null) {
            return null;
        }
        // the selected font must come before sun-exta, or sun-exta would supply the CJK glyphs it covers
        $this->mpdf->backupSubsFont = $font->addToBackupFonts((array) $this->mpdf->backupSubsFont);
        return $font->value;
    }

    /**
     * Get the contents of assets/pdf.min.css
     */
    protected function getCss(): string
    {
        $assetsFs = FsTools::getFs(dirname(__DIR__, 2) . '/web/assets');
        return $assetsFs->read('pdf.min.css');
    }
}
