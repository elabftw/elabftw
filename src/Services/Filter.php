<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Services;

use DateTimeImmutable;
use Elabftw\Elabftw\FsTools;
use Elabftw\Exceptions\ImproperActionException;
use HTMLPurifier;
use HTMLPurifier_HTML5Config;
use Symfony\Component\HttpFoundation\InputBag;
use ValueError;

use function filter_var;
use function strlen;
use function strtolower;
use function trim;
use function _;
use function ctype_alpha;
use function explode;
use function pathinfo;
use function preg_replace;
use function str_replace;
use function grapheme_extract;
use function sprintf;

use const FILTER_VALIDATE_INT;
use const GRAPHEME_EXTR_MAXBYTES;
use const GRAPHEME_EXTR_MAXCHARS;

/**
 * When values need to be filtered
 */
final class Filter
{
    // Conservative byte limit for ZIP extraction compatibility with Windows MAX_PATH.
    // https://learn.microsoft.com/en-us/windows/win32/fileio/maximum-file-path-limitation
    private const int MAX_FILESYSTEM_TITLE_BYTES = 100;

    // Step bodies are stored in TEXT columns, whose capacity is measured in bytes.
    private const int MAX_STEP_BODY_BYTES = 65535;

    /**
     * ~= max size of MEDIUMTEXT in MySQL for UTF-8
     * But here it's less than that because while trying different sizes
     * I found this value to work, but not above.
     * Anyway, a few millions characters should be enough to report an experiment.
     */
    private const int MAX_BODY_SIZE = 4120000;

    public static function toBinary(string|bool|int $input): int
    {
        // special case for uncheck checkboxes
        if ($input === 'off') {
            return 0;
        }
        return $input ? 1 : 0;
    }

    public static function toPureString(string $input): string
    {
        $config = HTMLPurifier_HTML5Config::createDefault();
        // configure the cache for htmlpurifier
        $tmpDir = FsTools::getCacheFolder('purifier');
        $config->set('Cache.SerializerPath', $tmpDir);
        $config->set('HTML.Allowed', '');
        $config->set('AutoFormat.RemoveEmpty', true);
        return new HTMLPurifier($config)->purify(trim($input));
    }

    /**
     * Return 0 or 1 if input is on. Used for UCP.
     */
    public static function onToBinary(?string $input): int
    {
        return $input === 'on' ? 1 : 0;
    }

    public static function firstLetter(string $input): string
    {
        $key = $input[0] ?? '';
        if (ctype_alpha($key)) {
            return $key;
        }
        throw new ImproperActionException('Incorrect value: must be a letter.');
    }

    /**
     * Return the date in a readable format
     * example: 2014-01-12 -> "Sunday, January 12, 2014"
     */
    public static function formatLocalDate(DateTimeImmutable $input): string
    {
        return $input->format('l, F j, Y');
    }

    /**
     * Returns an array (key => value) containing date and time
     * example : "2024-10-16 17:12:47" -> ["date" => "2024-10-16", "time" => "17:12:47"]
     */
    public static function separateDateAndTime(string $input): array
    {
        $date = explode(' ', $input);
        return array(
            'date' => $date[0],
            'time' => $date[1] ?? '',
        );
    }

    /**
     * Simply sanitize email
     */
    public static function sanitizeEmail(string $input): string
    {
        $output = filter_var($input, FILTER_SANITIZE_EMAIL);
        /** @psalm-suppress TypeDoesNotContainType see https://github.com/vimeo/psalm/issues/10561 */
        if ($output === false) {
            return '';
        }
        // make it lowercase every time
        return trim(strtolower($output));
    }

    /**
     * Trim a title, remove line breaks and limit it to 255 Unicode code points.
     *
     * @param string $input The title to sanitize
     * @return string Will return Untitled if there is no input.
     */
    public static function title(string $input): string
    {
        return self::truncateStringToChars(self::singleLine($input), 255);
    }

    /**
     * Normalize a step and reject content that exceeds its TEXT column's byte limit.
     */
    public static function step(string $input): string
    {
        $step = self::singleLine($input);
        if (strlen($step) > self::MAX_STEP_BODY_BYTES) {
            throw new ImproperActionException(sprintf(_('Step is too long! (maximum: %d bytes)'), self::MAX_STEP_BODY_BYTES));
        }
        return $step;
    }

    public static function toAsciiSlug(string $input): string
    {
        return new FileSlugger()->slug($input)->toString();
    }

    /**
     * Use grapheme_extract to truncate strings correctly: meaning not in the middle of a grapheme like が
     */
    public static function truncateString(string $input, int $size = self::MAX_FILESYSTEM_TITLE_BYTES): string
    {
        return self::truncateWithGrapheme($input, $size, GRAPHEME_EXTR_MAXBYTES);
    }

    /**
     * This one uses characters instead of bytes
     */
    public static function truncateStringToChars(string $input, int $size): string
    {
        return self::truncateWithGrapheme($input, $size, GRAPHEME_EXTR_MAXCHARS);
    }

    /**
     * Convert a filename to an ASCII slug while preserving its extension.
     * This method expects a filename, not a title or a path.
     * Use forFilesystemTitle() for user's titles containing Unicode.
     */
    public static function forFilesystem(string $input): string
    {
        // need to split the extension out of it or the . will be replaced, too
        $safe = self::toAsciiSlug(pathinfo($input, PATHINFO_FILENAME));

        $ext = pathinfo($input, PATHINFO_EXTENSION);
        if ($ext) {
            // re-attach extension
            return $safe . '.' . $ext;
        }
        return $safe;
    }

    public static function forFilesystemTitle(string $input): string
    {
        try {
            $Slugger = new FileSlugger();
            $safe = $Slugger->nonEmptyUnicodeSlug($input)->toString();
            // Normalize before limiting bytes, then validate the truncated prefix again.
            return $Slugger->nonEmptyUnicodeSlug(self::truncateString($safe))->toString();
        } catch (ValueError) {
            return _('Untitled');
        }
    }

    /**
     * Read an int from the request. An empty value (?scope=) is the same as no value: the default is used.
     * InputBag::getInt() throws on an empty string since Symfony 7.
     *
     * @param InputBag<*> $bag
     */
    public static function intFromBag(InputBag $bag, string $name, int $default = 0): int
    {
        return ($bag->all()[$name] ?? '') === '' ? $default : $bag->getInt($name);
    }

    /**
     * Read an int from the cookies. An invalid value is ignored instead of throwing:
     * the browser sends it with every request, so the user would be stuck until the cookie is removed.
     *
     * @param InputBag<*> $cookies
     */
    public static function intFromCookies(InputBag $cookies, string $name): int
    {
        return (int) filter_var($cookies->all()[$name] ?? null, FILTER_VALIDATE_INT);
    }

    public static function intOrNull(string|int $input): ?int
    {
        $res = (int) $input;
        if ($res === 0) {
            return null;
        }
        return $res;
    }

    /**
     * An hexit is an hexadecimal digit: 0 to 9 and a to f
     */
    public static function hexits(string $input): string
    {
        $res = preg_replace('/[^[:xdigit:]]/', '', $input);
        if ($res === null) {
            return '';
        }
        return $res;
    }

    /**
     * Sanitize body with a list of allowed html tags.
     *
     * @param string $input Body to sanitize
     * @return string The sanitized body or empty string if there is no input
     */
    public static function body(?string $input = null): string
    {
        $input = self::validateBodySize($input);
        // create base config for html5
        $config = HTMLPurifier_HTML5Config::createDefault();
        // allow only certain elements
        $config->set('HTML.Allowed', 'div[class|style],br,p[class|style],sub,img[src|class|style|width|height],sup,strong,b,em,u,a[href|target],s,span[style],ul[style],li[style],ol[style],dl,dt,dd,blockquote,h1[class|style],h2[class|style],h3[class|style],h4[class|style],h5[class|style],h6[class|style],hr,table[style|data-table-sort|border],tr[style],td[style|colspan|rowspan],th[style|colspan|rowspan],code,source[src|type],video[src|controls|style|width|height],audio[src|controls],pre[class],details[class|open],summary,caption,figure[class],figcaption');
        $config->set('Attr.AllowedFrameTargets', array('_blank'));
        $config->set('HTML.TargetBlank', true);
        // configure the cache for htmlpurifier
        $tmpDir = FsTools::getCacheFolder('purifier');
        $config->set('Cache.SerializerPath', $tmpDir);
        // allow "display" attribute for centering images
        $config->set('CSS.AllowTricky', true);
        $config->set('Attr.AllowedClasses', array(
            'language-bash',
            'language-c',
            'language-cpp',
            'language-css',
            'language-diff',
            'language-fortran',
            'language-go',
            'language-igor',
            'language-java',
            'language-javascript',
            'language-json',
            'language-julia',
            'language-latex',
            'language-lua',
            'language-makefile',
            'language-matlab',
            'language-perl',
            'language-php',
            'language-python',
            'language-r',
            'language-ruby',
            'language-rust',
            'language-sql',
            'language-tcl',
            'language-vhdl',
            'language-yaml',
            'mce-accordion',
            'page-break',
            'image',
            'align-left',
            'align-center',
            'align-right',
        ));
        // note: hyphens and word-break are not supported
        $config->set('CSS.AllowedProperties', array(
            'background-color',
            'border',
            'border-color',
            'color',
            'display', // see #3368
            'font-family',
            'font-size', // see #5873
            'font-style',
            'font-weight',
            'font-variant',
            'height',
            'line-height',
            'list-style-type',
            'margin-left',
            'margin-right',
            'min-width',
            'text-align',
            'text-decoration',
            'word-spacing',
            'width',
            'white-space',
        ));
        // allow any image size, see #3800
        $config->set('CSS.MaxImgLength', null);
        $config->set('HTML.MaxImgLength', null);
        // allow 'data-table-sort' attribute to indicate that a table shall be sortable by js
        if ($def = $config->maybeGetRawHTMLDefinition()) {
            $def->addAttribute('table', 'data-table-sort', 'Enum#true');
            $def->addAttribute('table', 'border', 'Pixels');
        }

        $purifier = new HTMLPurifier($config);
        return $purifier->purify($input);
    }

    public static function bodyMarkdown(?string $input = null): string
    {
        return self::validateBodySize($input);
    }

    public static function pem(string $pem): string
    {
        // Trim outer whitespace
        $pem = trim($pem);

        // Drop the header and footer lines if present
        $pem = preg_replace('/-----BEGIN CERTIFICATE-----/', '', $pem);
        $pem = preg_replace('/-----END CERTIFICATE-----/', '', $pem ?? '');

        // Remove all whitespace (newlines, spaces, tabs)
        return str_replace(array("\r", "\n", ' ', "\t"), '', $pem ?? '');
    }

    public static function nullableHexColor(?string $input): ?string
    {
        if ($input === null || $input === '') {
            return null;
        }
        return Check::color($input);
    }

    private static function singleLine(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return _('Untitled');
        }
        // Remove line breaks to avoid problems in JavaScript link list generation on editXP.
        return str_replace(array("\r\n", "\n", "\r"), ' ', $input);
    }

    private static function truncateWithGrapheme(string $input, int $size, int $type): string
    {
        if ($input === '') {
            return '';
        }
        $truncated = grapheme_extract($input, $size, $type);

        if ($truncated === false) {
            throw new ImproperActionException(sprintf('Error reducing string to size %d!', $size));
        }

        return $truncated;
    }

    private static function validateBodySize(?string $input): string
    {
        if ($input === null) {
            return '';
        }
        // use strlen() instead of mb_strlen() because we want the size in bytes
        if (strlen($input) > self::MAX_BODY_SIZE) {
            throw new ImproperActionException('Content is too big! Cannot save!');
        }
        return $input;
    }
}
