<?php

declare(strict_types=1);
/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Enums;

use Elabftw\Exceptions\ImproperActionException;

use function array_keys;
use function dirname;

class CjkFontTest extends \PHPUnit\Framework\TestCase
{
    public function testFromLanguage(): void
    {
        $this->assertSame(CjkFont::NotoSansJp, CjkFont::fromLanguage(Language::Japanese));
        $this->assertSame(CjkFont::NotoSansKr, CjkFont::fromLanguage(Language::Korean));
        $this->assertSame(CjkFont::SunExtA, CjkFont::fromLanguage(Language::Chinese));
        $this->assertSame(CjkFont::SunExtA, CjkFont::fromLanguage(Language::ChineseTraditional));
        $this->assertNull(CjkFont::fromLanguage(Language::French));
    }

    public function testFromParam(): void
    {
        $this->assertSame(CjkFont::NotoSansJp, CjkFont::fromParam('ja'));
        $this->assertSame(CjkFont::NotoSansKr, CjkFont::fromParam('ko'));
        $this->assertSame(CjkFont::SunExtA, CjkFont::fromParam('zh'));
        // every value offered in the export modal is accepted
        foreach (array_keys(CjkFont::getParamsHuman()) as $param) {
            CjkFont::fromParam($param);
        }
    }

    public function testFromParamInvalid(): void
    {
        $this->expectException(ImproperActionException::class);
        CjkFont::fromParam('fr');
    }

    public function testAddToBackupFonts(): void
    {
        // mpdf default
        $default = array('dejavusanscondensed', 'freesans', 'sun-exta');
        $this->assertSame(
            array('dejavusanscondensed', 'freesans', 'notosansjp', 'sun-exta'),
            CjkFont::NotoSansJp->addToBackupFonts($default),
        );
        $this->assertSame(
            array('dejavusanscondensed', 'freesans', 'notosanskr', 'sun-exta'),
            CjkFont::NotoSansKr->addToBackupFonts($default),
        );
        // no duplicate when the font is already in the list
        $this->assertSame($default, CjkFont::SunExtA->addToBackupFonts($default));
        $this->assertSame(
            array('dejavusanscondensed', 'notosansjp', 'sun-exta'),
            CjkFont::NotoSansJp->addToBackupFonts(array('notosansjp', 'dejavusanscondensed', 'sun-exta')),
        );
        // appended when sun-exta is absent
        $this->assertSame(
            array('dejavusanscondensed', 'notosansjp'),
            CjkFont::NotoSansJp->addToBackupFonts(array('dejavusanscondensed')),
        );
        $this->assertSame(array('sun-exta'), CjkFont::SunExtA->addToBackupFonts(array()));
    }

    public function testFontFilesArePresent(): void
    {
        $fontDir = dirname(__DIR__, 3) . '/web/assets/fonts';
        foreach (CjkFont::getFontData() as $files) {
            foreach ($files as $file) {
                $this->assertFileExists($fontDir . '/' . $file);
            }
        }
    }
}
