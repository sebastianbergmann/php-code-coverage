<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Report\Jsonl;

use function array_map;
use function count;
use function usort;
use SebastianBergmann\CodeCoverage\Data\ProcessedBranchCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Util\SourceExcerpt;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final readonly class BranchCoverage
{
    public int $executed;
    public int $total;

    /**
     * @var list<int>
     */
    public array $uncoveredLines;

    /**
     * The branches that were not executed and that the driver described in
     * terms of the source code: the line they are reported for, the code that
     * they belong to, and their outcome.
     *
     * @var list<array{line: int, code: non-empty-string, outcome: non-empty-string}>
     */
    public array $uncoveredOutcomes;

    /**
     * @param array<int, ProcessedBranchCoverageData> $branches
     * @param ?string                                 $source   the source of the file, null when it is not known
     */
    public static function fromBranches(array $branches, ?string $source = null): self
    {
        $executed          = 0;
        $uncoveredLines    = [];
        $uncoveredOutcomes = [];

        foreach ($branches as $branch) {
            if ($branch->hit === []) {
                for ($line = $branch->line_start; $line <= $branch->line_end; $line++) {
                    $uncoveredLines[] = $line;
                }

                if ($source !== null && $branch->source !== null) {
                    $code = SourceExcerpt::between($source, $branch->source['start'], $branch->source['end']);

                    if ($code !== null) {
                        $uncoveredOutcomes[] = [
                            'start'   => $branch->source['start'],
                            'line'    => $branch->line_end,
                            'code'    => $code,
                            'outcome' => $branch->source['outcome'],
                        ];
                    }
                }

                continue;
            }

            $executed++;

            // A block with a single outgoing edge is not a decision; an edge
            // out of it that was never taken means the block left the function
            // rather than that a branch was missed
            if (count($branch->out) < 2) {
                continue;
            }

            foreach ($branch->out as $edge => $destination) {
                // The edge to the exit of the function is not reported as taken,
                // not even when it was taken
                if ($destination === Driver::BRANCH_EXIT) {
                    continue;
                }

                if (($branch->out_hit[$edge] ?? 0) > 0) {
                    continue;
                }

                $uncoveredLines[] = $branch->line_end;

                break;
            }
        }

        // In the order of the source, whatever the order of the branches is
        usort(
            $uncoveredOutcomes,
            static fn (array $a, array $b): int => $a['start'] <=> $b['start'],
        );

        return new self(
            $executed,
            count($branches),
            $uncoveredLines,
            array_map(
                static fn (array $outcome): array => ['line' => $outcome['line'], 'code' => $outcome['code'], 'outcome' => $outcome['outcome']],
                $uncoveredOutcomes,
            ),
        );
    }

    /**
     * @param list<int>                                                                 $uncoveredLines
     * @param list<array{line: int, code: non-empty-string, outcome: non-empty-string}> $uncoveredOutcomes
     */
    private function __construct(int $executed, int $total, array $uncoveredLines, array $uncoveredOutcomes)
    {
        $this->executed          = $executed;
        $this->total             = $total;
        $this->uncoveredLines    = $uncoveredLines;
        $this->uncoveredOutcomes = $uncoveredOutcomes;
    }
}
