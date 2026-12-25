<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Data;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use SebastianBergmann\CodeCoverage\TestCase;

/**
 * @phpstan-import-type BranchCoverageType from RawCodeCoverageData
 * @phpstan-import-type FunctionCoverageType from RawCodeCoverageData
 * @phpstan-import-type PathCoverageType from RawCodeCoverageData
 */
#[CoversClass(ForeachLoopNormalizer::class)]
#[Small]
final class ForeachLoopNormalizerTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{array<int, BranchCoverageType>}>
     */
    public static function branchesWithoutForeachLoopProvider(): array
    {
        return [
            'branch that does not continue with the instruction that follows it' => [
                [
                    0 => self::branch(0, 4, [7, 9]),
                    5 => self::branch(5, 5, [6, 9]),
                    6 => self::branch(6, 8, [5]),
                    9 => self::branch(9, 9, []),
                ],
            ],
            'branch with one successor' => [
                [
                    0 => self::branch(0, 4, [5]),
                    5 => self::branch(5, 5, [6, 9]),
                    6 => self::branch(6, 8, [5]),
                    9 => self::branch(9, 9, []),
                ],
            ],
            'branch that is followed by a branch that was removed' => [
                [
                    0 => self::branch(0, 4, [5, 9]),
                    9 => self::branch(9, 9, []),
                ],
            ],
            'branch that is followed by a branch with more than one instruction' => [
                [
                    0 => self::branch(0, 3, [4, 9]),
                    4 => self::branch(4, 5, [6, 9]),
                    6 => self::branch(6, 8, [9]),
                    9 => self::branch(9, 9, []),
                ],
            ],
            'branch that is followed by a branch with one successor' => [
                [
                    0 => self::branch(0, 4, [5, 9]),
                    5 => self::branch(5, 5, [9]),
                    9 => self::branch(9, 9, []),
                ],
            ],
            'branch that is followed by a branch with another exit' => [
                [
                    0 => self::branch(0, 4, [5, 9]),
                    5 => self::branch(5, 5, [6, 8]),
                    6 => self::branch(6, 7, [8]),
                    8 => self::branch(8, 8, [9]),
                    9 => self::branch(9, 9, []),
                ],
            ],
        ];
    }

    /**
     * @param array<int, BranchCoverageType> $branches
     */
    #[DataProvider('branchesWithoutForeachLoopProvider')]
    public function testDoesNotChangeFunctionWithoutForeachLoop(array $branches): void
    {
        $functionData = [
            'branches' => $branches,
            'paths'    => [
                0 => self::path([0, 5, 9], 1),
                1 => self::path([0, 9], 0),
            ],
        ];

        $this->assertSame($functionData, (new ForeachLoopNormalizer)->normalize($functionData));
    }

    public function testRemovesEdgeAndPathThatCannotBeTakenWhenArrayIsIterated(): void
    {
        $this->assertSame(
            [
                'branches' => [
                    0 => self::branch(0, 4, [5], 1, [1]),
                    5 => self::branch(5, 5, [6, 9], 1, [1, 1]),
                    6 => self::branch(6, 8, [5], 1, [1]),
                    9 => self::branch(9, 9, [], 1),
                ],
                'paths' => [
                    0 => self::path([0, 5, 6, 5, 9], 1),
                    1 => self::path([0, 5, 9], 0),
                ],
            ],
            (new ForeachLoopNormalizer)->normalize(
                [
                    'branches' => [
                        0 => self::branch(0, 4, [5, 9], 1, [1, 0]),
                        5 => self::branch(5, 5, [6, 9], 1, [1, 1]),
                        6 => self::branch(6, 8, [5], 1, [1]),
                        9 => self::branch(9, 9, [], 1),
                    ],
                    'paths' => [
                        0 => self::path([0, 5, 6, 5, 9], 1),
                        1 => self::path([0, 5, 9], 0),
                        2 => self::path([0, 9], 0),
                    ],
                ],
            ),
        );
    }

    public function testIterationOfObjectWithoutElementsCoversThatBodyOfLoopIsNotExecuted(): void
    {
        $this->assertSame(
            [
                'branches' => [
                    0 => self::branch(0, 4, [5], 1, [1]),
                    5 => self::branch(5, 5, [6, 9], 1, [0, 1]),
                    6 => self::branch(6, 8, [5], 0, [0]),
                    9 => self::branch(9, 9, [], 1),
                ],
                'paths' => [
                    0 => self::path([0, 5, 6, 5, 9], 0),
                    1 => self::path([0, 5, 9], 1),
                ],
            ],
            (new ForeachLoopNormalizer)->normalize(
                [
                    'branches' => [
                        0 => self::branch(0, 4, [5, 9], 1, [0, 1]),
                        5 => self::branch(5, 5, [6, 9], 0, [0, 0]),
                        6 => self::branch(6, 8, [5], 0, [0]),
                        9 => self::branch(9, 9, [], 1),
                    ],
                    'paths' => [
                        0 => self::path([0, 5, 6, 5, 9], 0),
                        1 => self::path([0, 5, 9], 0),
                        2 => self::path([0, 9], 1),
                    ],
                ],
            ),
        );
    }

    public function testNestedLoopsAreNormalized(): void
    {
        $functionData = (new ForeachLoopNormalizer)->normalize(
            [
                'branches' => [
                    0  => self::branch(0, 4, [5, 14]),
                    5  => self::branch(5, 5, [6, 14]),
                    6  => self::branch(6, 7, [8, 12]),
                    8  => self::branch(8, 8, [9, 12]),
                    9  => self::branch(9, 11, [8]),
                    12 => self::branch(12, 13, [5]),
                    14 => self::branch(14, 15, []),
                ],
                'paths' => [
                    0 => self::path([0, 5, 6, 8, 9, 8, 12, 5, 14], 0),
                    1 => self::path([0, 5, 6, 8, 12, 5, 14], 0),
                    2 => self::path([0, 5, 6, 12, 5, 14], 1),
                    3 => self::path([0, 5, 14], 0),
                    4 => self::path([0, 14], 1),
                ],
            ],
        );

        $this->assertSame([5], $functionData['branches'][0]['out'] ?? null);
        $this->assertSame([8], $functionData['branches'][6]['out'] ?? null);

        $this->assertSame(
            [
                0 => self::path([0, 5, 6, 8, 9, 8, 12, 5, 14], 0),
                1 => self::path([0, 5, 6, 8, 12, 5, 14], 1),
                3 => self::path([0, 5, 14], 1),
            ],
            $functionData['paths'],
        );
    }

    public function testKeepsPathForWhichThereIsNoOtherwiseEqualPath(): void
    {
        $functionData = (new ForeachLoopNormalizer)->normalize(
            [
                'branches' => [
                    0 => self::branch(0, 4, [5, 9]),
                    5 => self::branch(5, 5, [6, 9]),
                    6 => self::branch(6, 8, [5]),
                    9 => self::branch(9, 9, []),
                ],
                'paths' => [
                    0 => self::path([0, 5, 6, 5, 9], 0),
                    1 => self::path([0, 9], 1),
                ],
            ],
        );

        $this->assertSame(
            [
                0 => self::path([0, 5, 6, 5, 9], 0),
                1 => self::path([0, 5, 9], 1),
            ],
            $functionData['paths'],
        );
    }

    /**
     * @param list<int>                    $out
     * @param array<int, non-negative-int> $outHit
     *
     * @return BranchCoverageType
     */
    private static function branch(int $start, int $end, array $out, int $hit = 0, array $outHit = []): array
    {
        return [
            'op_start'   => $start,
            'op_end'     => $end,
            'line_start' => 1,
            'line_end'   => 1,
            'hit'        => $hit,
            'out'        => $out,
            'out_hit'    => $outHit,
        ];
    }

    /**
     * @param list<int> $path
     *
     * @return PathCoverageType
     */
    private static function path(array $path, int $hit): array
    {
        return [
            'path' => $path,
            'hit'  => $hit,
        ];
    }
}
