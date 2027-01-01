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

use function array_map;
use function array_search;
use function assert;
use function count;
use function explode;
use function implode;
use function intval;
use function max;
use function str_replace;
use function trim;
use SebastianBergmann\CodeCoverage\Driver\Driver;

/**
 * PHP compiles a foreach loop to an instruction that sets up the iteration and
 * an instruction that fetches the next element. Both can leave the loop:
 *
 *     set up:  ... FE_RESET   continues with fetch, or jumps to exit
 *     fetch:   FE_FETCH       continues with body, or jumps to exit
 *     body:    ... JMP fetch
 *     exit:    FE_FREE ...
 *
 * Xdebug therefore reports two ways not to execute the body of the loop. Which
 * one is taken does not depend on the code, but on the type of the iterable:
 * the instruction that sets up the iteration only leaves the loop when an object
 * without elements is iterated, never when an array without elements is iterated.
 * When only arrays are iterated then no test can cover the edge, and the paths
 * that contain it, that lead from the set up to the exit.
 *
 * This class replaces both ways with one, the one through the instruction that
 * fetches the next element: "the body of the loop is not executed" is one
 * outcome, and it is covered regardless of the type of the iterable.
 *
 * The instruction that fetches the next element is a branch of its own that has
 * no other instruction, directly follows the branch that sets up the iteration,
 * and has the same exit. No other language construct is compiled to branches for
 * which this is the case while code coverage is collected using Xdebug, because
 * each statement then begins with an additional instruction (EXT_STMT).
 *
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @phpstan-import-type BranchCoverageType from RawCodeCoverageData
 * @phpstan-import-type FunctionCoverageType from RawCodeCoverageData
 * @phpstan-import-type PathCoverageType from RawCodeCoverageData
 *
 * @phpstan-type LoopType array{edgeToFetch: int, edgeToExit: int, fetch: int, exit: int, edgeFromFetchToExit: int}
 */
final readonly class ForeachLoopNormalizer
{
    /**
     * @param FunctionCoverageType $functionData
     *
     * @return FunctionCoverageType
     */
    public function normalize(array $functionData): array
    {
        $loops = $this->loops($functionData['branches']);

        if ($loops === []) {
            return $functionData;
        }

        return [
            'branches' => $this->normalizeBranches($functionData['branches'], $loops),
            'paths'    => $this->normalizePaths($functionData['paths'], $loops),
        ];
    }

    /**
     * @param array<int, BranchCoverageType> $branches
     *
     * @return array<int, LoopType> keyed by the branch that sets up the iteration
     */
    private function loops(array $branches): array
    {
        $loops = [];

        foreach ($branches as $setUp => $branch) {
            $fetch       = $branch['op_end'] + 1;
            $edgeToFetch = array_search($fetch, $branch['out'], true);

            if ($edgeToFetch === false || count($branch['out']) !== 2 || !isset($branches[$fetch])) {
                continue;
            }

            if ($branches[$fetch]['op_start'] !== $branches[$fetch]['op_end'] || count($branches[$fetch]['out']) !== 2) {
                continue;
            }

            foreach ($branch['out'] as $edgeToExit => $exit) {
                $edgeFromFetchToExit = array_search($exit, $branches[$fetch]['out'], true);

                if ($edgeToExit === $edgeToFetch || $edgeFromFetchToExit === false) {
                    continue;
                }

                $loops[$setUp] = [
                    'edgeToFetch'         => $edgeToFetch,
                    'edgeToExit'          => $edgeToExit,
                    'fetch'               => $fetch,
                    'exit'                => $exit,
                    'edgeFromFetchToExit' => $edgeFromFetchToExit,
                ];
            }
        }

        return $loops;
    }

    /**
     * @param array<int, BranchCoverageType> $branches
     * @param array<int, LoopType>           $loops
     *
     * @return array<int, BranchCoverageType>
     */
    private function normalizeBranches(array $branches, array $loops): array
    {
        foreach ($loops as $setUp => $loop) {
            assert(isset($branches[$setUp], $branches[$loop['fetch']]));

            $setUpBranch = $branches[$setUp];
            $taken       = $setUpBranch['out_hit'][$loop['edgeToExit']] ?? 0;

            unset($setUpBranch['out'][$loop['edgeToExit']], $setUpBranch['out_hit'][$loop['edgeToExit']]);

            // An object without elements was iterated
            if ($taken > 0) {
                $fetchBranch = $branches[$loop['fetch']];

                $setUpBranch['out_hit'][$loop['edgeToFetch']]         = max($setUpBranch['out_hit'][$loop['edgeToFetch']] ?? 0, $taken);
                $fetchBranch['out_hit'][$loop['edgeFromFetchToExit']] = max($fetchBranch['out_hit'][$loop['edgeFromFetchToExit']] ?? 0, $taken);
                $fetchBranch['hit']                                   = max($fetchBranch['hit'], Driver::BRANCH_HIT);

                $branches[$loop['fetch']] = $fetchBranch;
            }

            $branches[$setUp] = $setUpBranch;
        }

        return $branches;
    }

    /**
     * A path that leaves a loop through the instruction that sets up the iteration
     * is removed when there is a path that leaves the loop through the instruction
     * that fetches the next element and that is otherwise the same. The paths that
     * are kept have the same identifiers as in the data reported by Xdebug.
     *
     * @param array<int, PathCoverageType> $paths
     * @param array<int, LoopType>         $loops
     *
     * @return array<int, PathCoverageType>
     */
    private function normalizePaths(array $paths, array $loops): array
    {
        $search  = [];
        $replace = [];

        foreach ($loops as $setUp => $loop) {
            $search[]  = '>' . $setUp . '>' . $loop['exit'] . '>';
            $replace[] = '>' . $setUp . '>' . $loop['fetch'] . '>' . $loop['exit'] . '>';
        }

        $pathIds          = [];
        $pathsToNormalize = [];

        // This is performed for every test and there can be thousands of paths:
        // comparing strings is considerably faster than comparing arrays
        foreach ($paths as $pathId => $path) {
            $key           = '>' . implode('>', $path['path']) . '>';
            $normalizedKey = str_replace($search, $replace, $key);

            if ($normalizedKey === $key) {
                if (!isset($pathIds[$key])) {
                    $pathIds[$key] = $pathId;
                }
            } else {
                $pathsToNormalize[$pathId] = $normalizedKey;
            }
        }

        foreach ($pathsToNormalize as $pathId => $key) {
            $hit = $paths[$pathId]['hit'] ?? Driver::BRANCH_NOT_HIT;

            unset($paths[$pathId]);

            if (!isset($pathIds[$key])) {
                $pathIds[$key] = $pathId;
            }

            $paths[$pathIds[$key]] = [
                'path' => $paths[$pathIds[$key]]['path'] ?? array_map(intval(...), explode('>', trim($key, '>'))),
                'hit'  => max($paths[$pathIds[$key]]['hit'] ?? Driver::BRANCH_NOT_HIT, $hit),
            ];
        }

        return $paths;
    }
}
