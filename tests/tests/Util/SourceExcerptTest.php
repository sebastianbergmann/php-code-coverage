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

use function str_repeat;
use function strlen;
use function strpos;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceExcerpt::class)]
#[Small]
final class SourceExcerptTest extends TestCase
{
    public function testReturnsTheCodeBetweenTwoOffsets(): void
    {
        $source = "<?php\nif (\$a > 0) {\n}\n";
        $start  = strpos($source, '$a');

        $this->assertIsInt($start);
        $this->assertSame('$a > 0', SourceExcerpt::between($source, $start, $start + 6));
    }

    public function testCollapsesWhitespaceAndLineBreaks(): void
    {
        $code   = "\$a === 1 &&\n        \$b   === 2";
        $source = '<?php return ' . $code . ';';

        $this->assertSame('$a === 1 && $b === 2', SourceExcerpt::between($source, 13, 13 + strlen($code)));
    }

    public function testCutsOffCodeThatIsLongerThanEightyColumns(): void
    {
        $code    = str_repeat('é', 100);
        $excerpt = SourceExcerpt::between($code, 0, strlen($code));

        $this->assertSame(str_repeat('é', 79) . '…', $excerpt);
    }

    public function testReturnsNullWhenTheOffsetsDoNotDescribeCodeOfTheSource(): void
    {
        $this->assertNull(SourceExcerpt::between('<?php', 3, 3));
        $this->assertNull(SourceExcerpt::between('<?php', 4, 3));
        $this->assertNull(SourceExcerpt::between('<?php', 0, 6));
        $this->assertNull(SourceExcerpt::between("<?php\n  \n", 5, 9));
    }
}
