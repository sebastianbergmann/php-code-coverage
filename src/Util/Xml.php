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

use const PHP_EOL;
use function assert;
use function libxml_clear_errors;
use function libxml_get_errors;
use function libxml_use_internal_errors;
use function mb_scrub;
use function preg_replace;
use DOMDocument;
use SebastianBergmann\CodeCoverage\XmlException;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final readonly class Xml
{
    /**
     * @throws XmlException
     *
     * @see https://bugs.php.net/bug.php?id=79191
     */
    /**
     * @return non-empty-string
     */
    public static function asString(DOMDocument $document): string
    {
        $xmlErrorHandling = libxml_use_internal_errors(true);

        $document->formatOutput       = true;
        $document->preserveWhiteSpace = false;

        $buffer = $document->saveXML();

        if ($buffer === false || $buffer === '') {
            // @codeCoverageIgnoreStart
            $message = 'Unable to generate the XML';

            foreach (libxml_get_errors() as $error) {
                $message .= PHP_EOL . $error->message;
            }

            throw new XmlException($message);
            // @codeCoverageIgnoreEnd
        }

        libxml_clear_errors();
        libxml_use_internal_errors($xmlErrorHandling);

        return $buffer;
    }

    /**
     * Replaces byte sequences that are not valid UTF-8 and removes characters
     * that are not allowed in XML 1.0, for instance the ESC character of an
     * ANSI escape sequence.
     *
     * The result is not escaped. Use this method for strings that are passed to
     * an API that takes care of escaping, for instance XMLWriter::writeAttribute().
     *
     * @see https://www.w3.org/TR/xml/#charsets
     */
    public static function sanitize(string $string): string
    {
        $string = preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            mb_scrub($string, 'UTF-8'),
        );

        assert($string !== null);

        return $string;
    }
}
