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
