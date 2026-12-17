<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\StaticAnalysis;

use function explode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[CoversClass(BytecodeDumpParser::class)]
#[Small]
#[Group('static-analysis')]
final class BytecodeDumpParserTest extends TestCase
{
    /**
     * Recorded with PHP 8.6 (opcache.opt_debug_level=0x40010000) for this file:
     *
     *  1 <?php declare(strict_types=1);
     *  2 final class Example
     *  3 {
     *  4     public int $value {
     *  5         set {
     *  6         }
     *  7     }
     *  8
     *  9     public function empty(int $a): void
     * 10     {
     * 11     }
     * 12
     * 13     public function sum(
     * 14         int $a,
     * 15         int $b,
     * 16     ): int {
     * 17         $sum = $a + $b;
     * 18
     * 19         return $sum;
     * 20     }
     * 21
     * 22     public function oneLine(): int { return 1; }
     * 23
     * 24     public function generator(): Generator
     * 25     {
     * 26         yield 1;
     * 27     }
     * 28 }
     * 29
     */
    private const string DUMP = <<<'EOT'
$_main:
     ; (lines=2, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:1-29
L0002 0000 DECLARE_CLASS_DELAYED string("example") string("")
L0029 0001 RETURN int(1)

Example::empty:
     ; (lines=2, args=1, vars=1, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:9-11
L0009 0000 CV0($a) = RECV 1
L0011 0001 RETURN null

Example::sum:
     ; (lines=8, args=2, vars=3, tmps=2)
     ; (before optimizer)
     ; /path/to/Example.php:13-20
L0014 0000 CV0($a) = RECV 1
L0015 0001 CV1($b) = RECV 2
L0017 0002 T3 = ADD CV0($a) CV1($b)
L0017 0003 ASSIGN CV2($sum) T3
L0019 0004 VERIFY_RETURN_TYPE CV2($sum)
L0019 0005 RETURN CV2($sum)
L0020 0006 VERIFY_RETURN_TYPE
L0020 0007 RETURN null
LIVE RANGES:
     3: 0002 - 0003 (tmp/var)

Example::oneLine:
     ; (lines=3, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:22-22
L0022 0000 RETURN int(1)
L0022 0001 VERIFY_RETURN_TYPE
L0022 0002 RETURN null

Example::generator:
     ; (lines=3, args=0, vars=0, tmps=1)
     ; (before optimizer)
     ; /path/to/Example.php:24-27
L0024 0000 GENERATOR_CREATE
L0026 0001 YIELD int(1)
L0027 0002 GENERATOR_RETURN null

Example::$value::set:
     ; (lines=2, args=1, vars=1, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:5-6
L0004 0000 CV0($value) = RECV 1
L0006 0001 RETURN null
EOT;

    public function testDeterminesExecutableLinesOfFile(): void
    {
        $this->assertSame(
            [
                '/path/to/Example.php' => [
                    11 => true,
                    17 => true,
                    19 => true,
                    22 => true,
                    26 => true,
                ],
            ],
            $this->parse(self::DUMP),
        );
    }

    #[TestDox('Does not count lines that only hold opcodes that Xdebug or PCOV do not report (RECV, VERIFY_RETURN_TYPE)')]
    public function testDoesNotCountLinesWithOnlyIgnoredOpcodes(): void
    {
        $lines = $this->parse(self::DUMP)['/path/to/Example.php'] ?? [];

        $this->assertArrayNotHasKey(9, $lines);
        $this->assertArrayNotHasKey(14, $lines);
        $this->assertArrayNotHasKey(15, $lines);
    }

    public function testDoesNotCountImplicitReturn(): void
    {
        $lines = $this->parse(self::DUMP)['/path/to/Example.php'] ?? [];

        $this->assertArrayNotHasKey(20, $lines);
        $this->assertArrayNotHasKey(27, $lines);
        $this->assertArrayNotHasKey(29, $lines);
    }

    public function testCountsImplicitReturnOfFunctionWithEmptyBody(): void
    {
        $this->assertArrayHasKey(11, $this->parse(self::DUMP)['/path/to/Example.php'] ?? []);
    }

    public function testDoesNotCountImplicitReturnOfPropertyHookWithEmptyBody(): void
    {
        $this->assertArrayNotHasKey(6, $this->parse(self::DUMP)['/path/to/Example.php'] ?? []);
    }

    public function testCountsExplicitReturnOnLastLineOfFunction(): void
    {
        $this->assertArrayHasKey(22, $this->parse(self::DUMP)['/path/to/Example.php'] ?? []);
    }

    public function testDoesNotCountCreationOfGenerator(): void
    {
        $this->assertArrayNotHasKey(24, $this->parse(self::DUMP)['/path/to/Example.php'] ?? []);
    }

    public function testDoesNotCountDeclarationOfClass(): void
    {
        $this->assertArrayNotHasKey(2, $this->parse(self::DUMP)['/path/to/Example.php'] ?? []);
    }

    public function testDeterminesExecutableLinesOfEachFileInDump(): void
    {
        $dump = <<<'EOT'
$_main:
     ; (lines=3, args=0, vars=0, tmps=1)
     ; (before optimizer)
     ; /path/to/first.php:1-4
L0003 0000 ECHO string("first")
L0004 0001 RETURN int(1)

$_main:
     ; (lines=2, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; C:\path\to\second.php:1-2
L0002 0000 ECHO string("second")
L0002 0001 RETURN int(1)

$_main:
     ; (lines=1, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; /path/to/third.php:1-1
L0001 0000 RETURN int(1)
EOT;

        $this->assertSame(
            [
                '/path/to/first.php'    => [3 => true],
                'C:\path\to\second.php' => [2 => true],
                '/path/to/third.php'    => [],
            ],
            $this->parse($dump),
        );
    }

    public function testDoesNotCountImplicitReturnOfFunctionThatReturnsByReference(): void
    {
        $dump = <<<'EOT'
Example::&values:
     ; (lines=4, args=0, vars=1, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:3-8
L0005 0000 ASSIGN CV0($values) array(...)
L0007 0001 VERIFY_RETURN_TYPE CV0($values)
L0007 0002 RETURN_BY_REF CV0($values)
L0008 0003 VERIFY_RETURN_TYPE
L0008 0004 RETURN_BY_REF (function) null
EOT;

        $this->assertSame(['/path/to/Example.php' => [5 => true, 7 => true]], $this->parse($dump));
    }

    public function testDoesNotCountCheckThatFunctionWhoseReturnTypeIsNeverDoesNotReturn(): void
    {
        $dump = <<<'EOT'
Example::fail:
     ; (lines=4, args=0, vars=0, tmps=1)
     ; (before optimizer)
     ; /path/to/Example.php:3-6
L0005 0000 T0 = NEW 0 string("Exception")
L0005 0001 DO_FCALL
L0005 0002 THROW T0
L0006 0003 VERIFY_NEVER_TYPE

Example::empty:
     ; (lines=1, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; /path/to/Example.php:8-10
L0010 0000 VERIFY_NEVER_TYPE
EOT;

        $this->assertSame(['/path/to/Example.php' => [5 => true, 10 => true]], $this->parse($dump));
    }

    /**
     * Recorded with PHP 8.6 for this method:
     *
     *  4     public function interpolation(int $value): void
     *  5     {
     *  6         $this->process(
     *  7             <<<EOT
     *  8 first
     *  9 second {$value}
     * 10 third
     * 11 EOT,
     * 12         );
     * 13     }
     */
    #[TestDox('Does not count line that only holds the opcode that begins the interpolation of a string (ROPE_INIT)')]
    public function testDoesNotCountLineThatOnlyHoldsOpcodeThatBeginsInterpolationOfString(): void
    {
        $dump = <<<'EOT'
Example::interpolation:
     ; (lines=8, args=1, vars=1, tmps=4)
     ; (before optimizer)
     ; /path/to/Example.php:4-13
L0004 0000 CV0($value) = RECV 1
L0006 0001 INIT_METHOD_CALL 1 THIS string("process")
L0008 0002 T2 = ROPE_INIT 3 string("first\nsecond ")
L0009 0003 T2 = ROPE_ADD 1 T2 CV0($value)
L0009 0004 T1 = ROPE_END 2 T2 string("\nthird")
L0009 0005 SEND_VAL_EX T1 1
L0006 0006 DO_FCALL
L0013 0007 RETURN null
LIVE RANGES:
     2: 0002 - 0004 (rope)
EOT;

        $this->assertSame(['/path/to/Example.php' => [6 => true, 9 => true]], $this->parse($dump));
    }

    /**
     * Recorded with PHP 8.6 for these methods:
     *
     * 15     public function everyPathReturns(): int
     * 16     {
     * 17         try {
     * 18             return $this->value();
     * 19         } catch (Exception) {
     * 20             return 0;
     * 21         } finally {
     * 22             $this->cleanup();
     * 23         }
     * 24     }
     * 25
     * 26     public function loop(array $values): void
     * 27     {
     * 28         foreach ($values as $value) {
     * 29             try {
     * 30                 if ($value === 1) {
     * 31                     continue;
     * 32                 }
     * 33
     * 34                 break;
     * 35             } finally {
     * 36                 $this->cleanup();
     * 37             }
     * 38         }
     * 39     }
     */
    public function testDoesNotCountJumpOverFinallyBlockButCountsBreakAndContinueThatLeaveTryBlock(): void
    {
        $dump = <<<'EOT'
Example::everyPathReturns:
     ; (lines=16, args=0, vars=0, tmps=3)
     ; (before optimizer)
     ; /path/to/Example.php:15-24
L0018 0000 INIT_METHOD_CALL 0 THIS string("value")
L0018 0001 T1 = DO_FCALL
L0018 0002 VERIFY_RETURN_TYPE T1
L0018 0003 T0 = FAST_CALL 0011 T1
L0018 0004 RETURN T1
L0018 0005 JMP 0009
L0019 0006 CATCH string("Exception")
L0020 0007 T0 = FAST_CALL 0011
L0020 0008 RETURN int(0)
L0021 0009 T0 = FAST_CALL 0011
L0021 0010 JMP 0014
L0022 0011 INIT_METHOD_CALL 0 THIS string("cleanup")
L0022 0012 DO_FCALL
L0022 0013 FAST_RET T0
L0024 0014 VERIFY_RETURN_TYPE
L0024 0015 RETURN null
LIVE RANGES:
     1: 0002 - 0004 (tmp/var)
EXCEPTION TABLE:
     0000, 0006, 0011, 0013

Example::loop:
     ; (lines=17, args=1, vars=2, tmps=4)
     ; (before optimizer)
     ; /path/to/Example.php:26-39
L0026 0000 CV0($values) = RECV 1
L0028 0001 T2 = FE_RESET_R CV0($values) 0015
L0028 0002 FE_FETCH_R T2 CV1($value) 0015
L0030 0003 T4 = IS_IDENTICAL CV1($value) int(1)
L0030 0004 JMPZ T4 0007
L0031 0005 T3 = FAST_CALL 0011
L0031 0006 JMP 0002
L0034 0007 T3 = FAST_CALL 0011
L0034 0008 JMP 0015
L0035 0009 T3 = FAST_CALL 0011
L0035 0010 JMP 0014
L0036 0011 INIT_METHOD_CALL 0 THIS string("cleanup")
L0036 0012 DO_FCALL
L0036 0013 FAST_RET T3
L0028 0014 JMP 0002
L0028 0015 FE_FREE T2
L0039 0016 RETURN null
LIVE RANGES:
     2: 0002 - 0015 (loop)
EXCEPTION TABLE:
     0003, -, 0011, 0013
EOT;

        $this->assertSame(
            [
                '/path/to/Example.php' => [
                    18 => true,
                    19 => true,
                    20 => true,
                    22 => true,
                    28 => true,
                    30 => true,
                    31 => true,
                    34 => true,
                    36 => true,
                ],
            ],
            $this->parse($dump),
        );
    }

    #[TestDox('Rejects dump without line numbers (PHP < 8.6)')]
    public function testRejectsDumpWithoutLineNumbers(): void
    {
        $dump = <<<'EOT'
$_main:
     ; (lines=2, args=0, vars=0, tmps=0)
     ; (before optimizer)
     ; /path/to/file.php:1-3
0000 ECHO string("file")
0001 RETURN int(1)
EOT;

        $this->assertNull((new BytecodeDumpParser)->parse(explode("\n", $dump)));
    }

    public function testReturnsNothingForEmptyDump(): void
    {
        $this->assertSame([], $this->parse(''));
    }

    /**
     * @return array<non-empty-string, array<positive-int, true>>
     */
    private function parse(string $dump): array
    {
        $result = (new BytecodeDumpParser)->parse(explode("\n", $dump));

        $this->assertNotNull($result);

        return $result;
    }
}
