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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(Xml::class)]
#[Small]
final class XmlTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{0: string, 1: string}>
     */
    public static function provider(): array
    {
        return [
            'valid string is not changed'                 => ["caf\u{E9} & <tag>\t\r\n\u{1F418}", "caf\u{E9} & <tag>\t\r\n\u{1F418}"],
            'byte that is not valid UTF-8 is replaced'    => ['a ? b', "a \x80 b"],
            'control character is removed'                => ['a [31mb', "a \x1b[31mb"],
            'noncharacters U+FFFE and U+FFFF are removed' => ['ab', "a\u{FFFE}\u{FFFF}b"],
        ];
    }

    #[DataProvider('provider')]
    public function testSanitizesString(string $expected, string $string): void
    {
        $this->assertSame($expected, Xml::sanitize($string));
    }
}
