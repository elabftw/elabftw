<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Enums;

use Elabftw\Exceptions\ImproperActionException;

use function array_filter;
use function array_keys;
use function array_search;
use function array_splice;
use function array_values;
use function count;
use function implode;
use function sprintf;

/**
 * The font family used in generated PDFs for Chinese, Japanese and Korean users
 * Han unification means a single font cannot render kanji, hanzi and hanja correctly for everyone,
 * so the font follows the language of the user.
 */
enum CjkFont: string
{
    // in web/assets/fonts
    case NotoSansJp = 'notosansjp';
    case NotoSansKr = 'notosanskr';

    // shipped with mpdf
    case SunExtA = 'sun-exta';

    public static function fromLanguage(Language $language): ?self
    {
        return match ($language) {
            Language::Japanese => self::NotoSansJp,
            Language::Korean => self::NotoSansKr,
            Language::Chinese, Language::ChineseTraditional => self::SunExtA,
            default => null,
        };
    }

    /**
     * Get the font from the cjk_font parameter of an export request
     * It lets the font follow the language of the text rather than the language of the interface:
     * a user with the interface in english can still get japanese glyph shapes for a japanese text
     */
    public static function fromParam(string $param): self
    {
        return match ($param) {
            'ja' => self::NotoSansJp,
            'ko' => self::NotoSansKr,
            'zh' => self::SunExtA,
            default => throw new ImproperActionException(sprintf(
                'Incorrect value for cjk_font parameter. Available values are: %s.',
                implode(', ', array_keys(self::getParamsHuman())),
            )),
        };
    }

    /**
     * Values of the cjk_font parameter, with their name for the export modal
     */
    public static function getParamsHuman(): array
    {
        return array(
            'ja' => Language::Japanese->toHuman(),
            'ko' => Language::Korean->toHuman(),
            'zh' => 'Chinese',
        );
    }

    /**
     * Place this font in mpdf's backupSubsFont list, right before sun-exta
     * Substitution goes through the list in order, so a font placed after sun-exta would never be used
     * for the kanji, kana and fullwidth forms that sun-exta covers.
     * The fonts before sun-exta (dejavusanscondensed and freesans by default) keep their position,
     * so the glyphs they supply in non CJK text don't change.
     * If sun-exta is absent from the list, the font is appended.
     */
    public function addToBackupFonts(array $backupFonts): array
    {
        // avoid duplicates, for instance with sun-exta itself
        $backupFonts = array_values(array_filter($backupFonts, fn(string $font): bool => $font !== $this->value));
        $position = array_search(self::SunExtA->value, $backupFonts, true);
        if ($position === false) {
            $position = count($backupFonts);
        }
        array_splice($backupFonts, $position, 0, array($this->value));
        return $backupFonts;
    }

    /**
     * Entries to add to mpdf's fontdata for the fonts it doesn't ship, indexed by style
     */
    public static function getFontData(): array
    {
        return array(
            self::NotoSansJp->value => array('R' => 'NotoSansJP-Regular.ttf', 'B' => 'NotoSansJP-Bold.ttf'),
            self::NotoSansKr->value => array('R' => 'NotoSansKR-Regular.ttf', 'B' => 'NotoSansKR-Bold.ttf'),
        );
    }
}
