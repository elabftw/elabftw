<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Markdown\DisplayMathExtension;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Exception\UnexpectedEncodingException;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\HttpFoundation\Request;

use function array_map;
use function bin2hex;
use function date;
use function htmlspecialchars;
use function implode;
use function pathinfo;
use function random_bytes;
use function mb_substr;
use function sha1;
use function str_split;
use function trim;
use function chr;
use function explode;
use function is_array;
use function ord;
use function sprintf;
use function vsprintf;
use function preg_match;
use function strtolower;

/**
 * Toolbelt full of useful functions
 */
final class Tools
{
    public static function getUuidv4(): string
    {
        // 16 bytes = 128 bits of random data
        $data = random_bytes(16);
        // Set version to 0100
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        // Set bits 6-7 to 10
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        // Output the 36 character UUID
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Convert markdown to html
     */
    public static function md2html(string $md): string
    {
        $config = array(
            'allow_unsafe_links' => false,
            'html_input' => 'strip',
            'max_nesting_level' => 42,
        );

        try {
            $environment = new Environment($config);
            $environment->addExtension(new CommonMarkCoreExtension());
            $environment->addExtension(new GithubFlavoredMarkdownExtension());
            $environment->addExtension(new DisplayMathExtension());
            $converter = new MarkdownConverter($environment);
            return trim($converter->convert($md)->getContent(), "\n");
        } catch (UnexpectedEncodingException) {
            // At least display invalid UTF-8 instead of returning unsanitized HTML.
            return self::eLabHtmlspecialchars($md);
        }
    }

    /**
     * Show the units in human format from bytes.
     *
     * @param int $bytes size in bytes
     */
    public static function formatBytes(int $bytes): string
    {
        $value = (float) $bytes;
        $unit = 'B';
        // step by 1024 so the unit matches the divisor (KiB, MiB…)
        foreach (array('KiB', 'MiB', 'GiB', 'TiB', 'PiB') as $nextUnit) {
            if ($value < 1024.0) {
                break;
            }
            $value /= 1024.0;
            $unit = $nextUnit;
        }
        return sprintf('%.2f %s', $value, $unit);
    }

    /**
     * Generate unique elabID
     *
     * @return string unique elabid with date in front of it
     */
    public static function generateElabid(): string
    {
        return date('Ymd') . '-' . sha1(bin2hex(random_bytes(16)));
    }

    /**
     * Get the extension of a file.
     *
     * @param string $filename path of the file
     * @return string file extension
     */
    public static function getExt(string $filename): string
    {
        // Get file extension
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        if ($ext === '') {
            return 'unknown';
        }

        return strtolower($ext);
    }

    public static function getIdFilterSql(array $idArr): string
    {
        if (!empty($idArr)) {
            return ' AND entity.id IN (' . implode(',', array_map('intval', $idArr)) . ')';
        }
        return ' AND entity.id IN (0)';
    }

    public static function getShortElabid(string $elabid): string
    {
        if (empty($elabid)) {
            return bin2hex(random_bytes(4));
        }
        return mb_substr(explode('-', $elabid)[1], 0, 8);
    }

    public static function printArr(array $arr): string
    {
        $html = '';
        if (empty($arr)) {
            return $html;
        }
        foreach ($arr as $key => $val) {
            if (is_array($val)) {
                $html .= sprintf(
                    '<li><span class="text-body-secondary">%s</span> <span class="fw-bold">⇒</span><ul>%s</ul></li>',
                    self::eLabHtmlspecialchars($key),
                    self::printArr($val),
                );
            } else {
                $html .= sprintf(
                    '<li><span class="text-body-secondary">%s</span> <span class="fw-bold">→</span> %s</li>',
                    self::eLabHtmlspecialchars($key),
                    self::eLabHtmlspecialchars($val),
                );
            }
        }
        return sprintf('<ul>%s</ul>', $html);
    }

    /**
     * @param (int|string) $string
     *
     * @psalm-param array-key $string
     */
    public static function eLabHtmlspecialchars(mixed $string): string
    {
        return htmlspecialchars((string) $string, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
    }

    public static function isPublicBrandingBinaryRequest(Request $request): bool
    {
        if ($request->getMethod() !== Request::METHOD_GET) {
            return false;
        }

        if ($request->query->getAlpha('format') !== 'binary') {
            return false;
        }

        return preg_match(
            '#/api/v2/instance/branding/[1-4]\?format=binary#',
            $request->getRequestUri(),
        ) === 1;
    }
}
