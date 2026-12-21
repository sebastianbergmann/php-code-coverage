<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Util;

use function mb_strimwidth;
use function mb_strwidth;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final readonly class SourceExcerpt
{
    private const int MAXIMUM_WIDTH = 80;

    /**
     * The code between two byte offsets of a source file on a single line:
     * whitespace, including line breaks, is collapsed, and code that is longer
     * than 80 columns is cut off.
     *
     * @param non-negative-int $start the offset of the first byte of the code
     * @param non-negative-int $end   the offset of the first byte after the code
     *
     * @return ?non-empty-string null when the offsets do not describe code of the source
     */
    public static function between(string $source, int $start, int $end): ?string
    {
        if ($start >= $end || $end > strlen($source)) {
            return null;
        }

        $excerpt = preg_replace('/\s+/', ' ', trim(substr($source, $start, $end - $start)));

        if ($excerpt === null || $excerpt === '') {
            return null;
        }

        if (mb_strwidth($excerpt, 'UTF-8') > self::MAXIMUM_WIDTH) {
            $excerpt = mb_strimwidth($excerpt, 0, self::MAXIMUM_WIDTH, '…', 'UTF-8');
        }

        if ($excerpt === '') {
            // @codeCoverageIgnoreStart
            return null;
            // @codeCoverageIgnoreEnd
        }

        return $excerpt;
    }
}
