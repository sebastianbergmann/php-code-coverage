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

use function array_diff_key;
use function array_flip;
use function array_key_exists;
use function array_keys;
use function is_array;
use function ksort;
use function max;
use SebastianBergmann\CodeCoverage\Driver\Driver;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @phpstan-import-type FunctionCoverageType from RawCodeCoverageData as RawFunctionCoverageType
 *
 * @phpstan-type TestIdType non-empty-string
 * @phpstan-type TestIndexType non-negative-int
 * @phpstan-type FunctionCoverageType array<non-empty-string, array<non-empty-string, ProcessedFunctionCoverageData>>
 * @phpstan-type LineCoverageType array<non-empty-string, array<positive-int, null|array<TestIndexType, positive-int>>>
 */
final class ProcessedCodeCoverageData
{
    /**
     * Line coverage data.
     * An array of filenames, each having an array of linenumbers, each executable line having a map of
     * test index to the number of times the testcase executed the line (1 for drivers that do not
     * collect hit counts).
     *
     * @var LineCoverageType
     */
    private array $lineCoverage = [];

    /**
     * Test case ids are interned: the first time a test case records coverage it is assigned the
     * next free index, and all per-line, per-branch, and per-path hit maps are keyed by that index
     * instead of the id string. This keeps the hit maps small and makes inserting and merging
     * cheap. Use testIds() to resolve an index back to the test case id.
     *
     * @var array<TestIdType, TestIndexType>
     */
    private array $testIdToIndex = [];

    /**
     * The next index that testIndex() will assign. Tracked separately instead of derived
     * from count($this->testIdToIndex) so that a sparse or non-zero-based index table
     * installed through setTestIds() cannot cause two test case ids to share an index.
     *
     * @var TestIndexType
     */
    private int $nextTestIndex = 0;

    /**
     * Function coverage data.
     * Maintains base format of raw data (@see RawCodeCoverageData), but each 'hit' entry is a map
     * of test index to the number of times the testcase traversed the branch or path (1 for drivers that do not
     * collect hit counts).
     *
     * @var FunctionCoverageType
     */
    private array $functionCoverage = [];

    /**
     * Files whose data was not collected by a driver but seeded from static analysis because no
     * test executed them. Which lines are executable for such a file is decided by static
     * analysis alone, whereas for an executed file it also depends on which lines the driver
     * reports. Merging both kinds of data for the same file would therefore count lines as not
     * executed that no driver ever reports, so merge() lets data collected by a driver replace
     * seeded data instead of merging it.
     *
     * @var array<non-empty-string, true>
     */
    private array $filesSeededFromStaticAnalysis = [];

    /**
     * Lines of functions and methods that were seeded from static analysis because the driver
     * did not report any of their lines, grouped by function or method. Like for files that were
     * seeded from static analysis, merge() lets data collected by a driver for such a function or
     * method replace the seeded data instead of merging it.
     *
     * @var array<non-empty-string, list<array<positive-int, true>>>
     */
    private array $codeUnitsSeededFromStaticAnalysis = [];

    /**
     * Whether the hit counts in this object are exact execution counts (the driver that collected
     * the data counts how often a line was executed) or only mean "executed at least once".
     */
    private bool $collectsHitCounts;
    private bool $lineCoverageSorted     = true;
    private bool $functionCoverageSorted = true;

    public function __construct(bool $collectsHitCounts = false)
    {
        $this->collectsHitCounts = $collectsHitCounts;
    }

    public function collectsHitCounts(): bool
    {
        return $this->collectsHitCounts;
    }

    /**
     * Lines that are reported for a file that was seen before are initialized when they were
     * not seen before: a driver does not necessarily report all lines of a file the first time
     * it reports data for that file. Xdebug 3.6, for instance, reports the lines of a function
     * that was compiled before the collection of code coverage data was started only after a
     * file was compiled while code coverage data was collected.
     */
    public function initializeUnseenData(RawCodeCoverageData $rawData): void
    {
        foreach ($rawData->lineCoverage() as $file => $lines) {
            if (!isset($this->lineCoverage[$file])) {
                $this->lineCoverage[$file] = [];
                $this->lineCoverageSorted  = false;
            }

            foreach (array_diff_key($lines, $this->lineCoverage[$file]) as $k => $v) {
                if ($v === Driver::LINE_NOT_EXECUTABLE) {
                    $this->lineCoverage[$file][$k] = null;
                } else {
                    $this->lineCoverage[$file][$k] = [];
                }
            }
        }

        foreach ($rawData->functionCoverage() as $file => $functions) {
            foreach ($functions as $functionName => $functionData) {
                if (isset($this->functionCoverage[$file][$functionName])) {
                    $this->initPreviouslySeenFunction($file, $functionName, $functionData);
                } else {
                    $this->initPreviouslyUnseenFunction($file, $functionName, $functionData);
                }
            }
        }
    }

    /**
     * Initializes the data for files that were not executed by any test from data that was seeded
     * from static analysis, see RawCodeCoverageData::fromUncoveredFile().
     */
    public function initializeUncoveredFiles(RawCodeCoverageData $rawData): void
    {
        foreach (array_keys($rawData->lineCoverage()) as $file) {
            if (!isset($this->lineCoverage[$file])) {
                $this->filesSeededFromStaticAnalysis[$file] = true;
            }
        }

        $this->initializeUnseenData($rawData);
    }

    /**
     * Initializes the data for a function or method, in a file for which data was collected,
     * from data that was seeded from static analysis because the driver did not report any line
     * of that function or method.
     *
     * @param non-empty-string         $file
     * @param array<positive-int, int> $lines the lines of the function or method
     */
    public function initializeUnreportedCodeUnit(string $file, array $lines): void
    {
        if (!isset($this->lineCoverage[$file]) || isset($this->filesSeededFromStaticAnalysis[$file])) {
            return;
        }

        $seededLines = [];

        foreach (array_diff_key($lines, $this->lineCoverage[$file]) as $line => $status) {
            if ($status === Driver::LINE_NOT_EXECUTABLE) {
                $this->lineCoverage[$file][$line] = null;
            } else {
                $this->lineCoverage[$file][$line] = [];
            }

            $seededLines[$line] = true;
        }

        if ($seededLines !== []) {
            $this->codeUnitsSeededFromStaticAnalysis[$file][] = $seededLines;
        }
    }

    /**
     * @param non-empty-string $testCaseId
     */
    public function markCodeAsExecutedByTestCase(string $testCaseId, RawCodeCoverageData $executedCode): void
    {
        $testIndex = $this->testIndex($testCaseId);

        foreach ($executedCode->lineCoverage() as $file => $lines) {
            if (!isset($this->lineCoverage[$file])) {
                $this->lineCoverage[$file] = [];
                $this->lineCoverageSorted  = false;
            }

            unset($this->filesSeededFromStaticAnalysis[$file]);

            if (isset($this->codeUnitsSeededFromStaticAnalysis[$file])) {
                $this->forgetCodeUnitsSeededFromStaticAnalysisThatWereExecuted($file, $lines);
            }

            $fileCoverage = &$this->lineCoverage[$file];

            foreach ($lines as $k => $v) {
                if ($v >= Driver::LINE_EXECUTED) {
                    $fileCoverage[$k][$testIndex] = ($fileCoverage[$k][$testIndex] ?? 0) + $v;
                }
            }

            unset($fileCoverage);
        }

        foreach ($executedCode->functionCoverage() as $file => $functions) {
            foreach ($functions as $functionName => $functionData) {
                if (!isset($this->functionCoverage[$file][$functionName])) {
                    continue;
                }

                $functionCoverage = $this->functionCoverage[$file][$functionName];

                foreach ($functionData['branches'] as $branchId => $branchData) {
                    if ($branchData['hit'] >= Driver::BRANCH_HIT) {
                        $functionCoverage->recordBranchHit($branchId, $testIndex, $branchData['hit'], $branchData['out_hit']);
                    }
                }

                foreach ($functionData['paths'] as $pathId => $pathData) {
                    if ($pathData['hit'] >= Driver::BRANCH_HIT) {
                        $functionCoverage->recordPathHit($pathId, $testIndex, $pathData['hit']);
                    }
                }
            }
        }
    }

    /**
     * @param LineCoverageType $lineCoverage
     */
    public function setLineCoverage(array $lineCoverage): void
    {
        $this->lineCoverage       = $lineCoverage;
        $this->lineCoverageSorted = false;
    }

    /**
     * @return LineCoverageType
     */
    public function lineCoverage(): array
    {
        $this->sortLineCoverage();

        return $this->lineCoverage;
    }

    /**
     * @param FunctionCoverageType $functionCoverage
     */
    public function setFunctionCoverage(array $functionCoverage): void
    {
        $this->functionCoverage       = $functionCoverage;
        $this->functionCoverageSorted = false;
    }

    /**
     * @return FunctionCoverageType
     */
    public function functionCoverage(): array
    {
        if (!$this->functionCoverageSorted) {
            ksort($this->functionCoverage);

            $this->functionCoverageSorted = true;
        }

        return $this->functionCoverage;
    }

    /**
     * @return list<non-empty-string>
     */
    public function coveredFiles(): array
    {
        $this->sortLineCoverage();

        return array_keys($this->lineCoverage);
    }

    /**
     * @param array<TestIndexType, TestIdType> $testIds
     */
    public function setTestIds(array $testIds): void
    {
        $this->testIdToIndex = array_flip($testIds);
        $this->nextTestIndex = 0;

        if ($testIds !== []) {
            $this->nextTestIndex = max(array_keys($testIds)) + 1;
        }
    }

    /**
     * @return array<TestIndexType, TestIdType>
     */
    public function testIds(): array
    {
        return array_flip($this->testIdToIndex);
    }

    /**
     * @param non-empty-string $oldFile
     * @param non-empty-string $newFile
     */
    public function renameFile(string $oldFile, string $newFile): void
    {
        if ($oldFile === $newFile) {
            return;
        }

        if (isset($this->lineCoverage[$oldFile])) {
            $this->lineCoverage[$newFile] = $this->lineCoverage[$oldFile];
            $this->lineCoverageSorted     = false;
        }

        if (isset($this->functionCoverage[$oldFile])) {
            $this->functionCoverage[$newFile] = $this->functionCoverage[$oldFile];
            $this->functionCoverageSorted     = false;
        }

        if (isset($this->filesSeededFromStaticAnalysis[$oldFile])) {
            $this->filesSeededFromStaticAnalysis[$newFile] = true;
        }

        if (isset($this->codeUnitsSeededFromStaticAnalysis[$oldFile])) {
            $this->codeUnitsSeededFromStaticAnalysis[$newFile] = $this->codeUnitsSeededFromStaticAnalysis[$oldFile];
        }

        unset(
            $this->lineCoverage[$oldFile],
            $this->functionCoverage[$oldFile],
            $this->filesSeededFromStaticAnalysis[$oldFile],
            $this->codeUnitsSeededFromStaticAnalysis[$oldFile],
        );
    }

    /**
     * Hit counts for a test case that occurs in both operands are combined with max(), not summed:
     * the same test case id on both sides means the same test execution was observed twice (for
     * example when coverage data collected in parallel is merged), not that the test ran twice.
     * This preserves the deduplication semantics of the list-based representation that was used
     * before hit counts were recorded. Accumulation of hit counts within a single test run
     * happens in markCodeAsExecutedByTestCase() and recordHit() instead.
     *
     * The merged data only contains exact hit counts if both operands do.
     *
     * Data for a file that was seeded from static analysis is replaced by data for that file
     * that was collected by a driver, it is not merged with it. The same is true for data for a
     * function or method that was seeded from static analysis.
     */
    public function merge(self $newData): void
    {
        $this->collectsHitCounts = $this->collectsHitCounts && $newData->collectsHitCounts;

        [$newLineCoverage, $newFunctionCoverage] = $this->withTestIndexesRemappedToThisObject($newData);

        $filesToSkip = [];

        foreach ($newLineCoverage as $file => $lines) {
            if (!isset($this->lineCoverage[$file])) {
                $this->lineCoverage[$file] = $lines;
                $this->lineCoverageSorted  = false;

                if (isset($newData->filesSeededFromStaticAnalysis[$file])) {
                    $this->filesSeededFromStaticAnalysis[$file] = true;
                }

                if (isset($newData->codeUnitsSeededFromStaticAnalysis[$file])) {
                    $this->codeUnitsSeededFromStaticAnalysis[$file] = $newData->codeUnitsSeededFromStaticAnalysis[$file];
                }

                continue;
            }

            if (isset($newData->filesSeededFromStaticAnalysis[$file])) {
                $filesToSkip[$file] = true;

                continue;
            }

            if (isset($this->filesSeededFromStaticAnalysis[$file])) {
                $this->lineCoverage[$file] = $lines;
                $this->lineCoverageSorted  = false;

                unset($this->functionCoverage[$file], $this->filesSeededFromStaticAnalysis[$file]);

                if (isset($newData->codeUnitsSeededFromStaticAnalysis[$file])) {
                    $this->codeUnitsSeededFromStaticAnalysis[$file] = $newData->codeUnitsSeededFromStaticAnalysis[$file];
                }

                continue;
            }

            $fileCoverage = &$this->lineCoverage[$file];

            $lines = $this->withoutCodeUnitsSeededFromStaticAnalysisThatWereReportedByDriver(
                $file,
                $fileCoverage,
                $lines,
                $newData->codeUnitsSeededFromStaticAnalysis[$file] ?? [],
            );

            foreach ($lines as $line => $data) {
                // The data for a line is replaced by data with a higher
                // priority:
                //
                // 1 = the line is not set
                // 2 = the line has not been tested
                // 3 = the line is dead code
                // 4 = the line has been tested
                //
                // The priorities are determined here, and not by a method
                // that is called twice for each line that is merged.
                if ($data === null) {
                    $thatPriority = 3;
                } elseif ($data === []) {
                    $thatPriority = 2;
                } else {
                    $thatPriority = 4;
                }

                if (!array_key_exists($line, $fileCoverage)) {
                    $thisPriority = 1;
                } elseif ($fileCoverage[$line] === null) {
                    $thisPriority = 3;
                } elseif ($fileCoverage[$line] === []) {
                    $thisPriority = 2;
                } else {
                    $thisPriority = 4;
                }

                if ($thatPriority > $thisPriority) {
                    $fileCoverage[$line] = $data;
                } elseif ($thatPriority === $thisPriority &&
                    is_array($data) &&
                    array_key_exists($line, $fileCoverage) &&
                    is_array($fileCoverage[$line])) {
                    // The hits are merged into the line's hit map in place:
                    // merging them into a copy would copy the hits of every
                    // test merged so far, which made merging the coverage of
                    // many tests that execute the same line quadratic.
                    HitMap::mergeInto($fileCoverage[$line], $data);
                }
            }

            unset($fileCoverage);
        }

        foreach ($newFunctionCoverage as $file => $functions) {
            if (isset($filesToSkip[$file])) {
                continue;
            }

            if (!isset($this->functionCoverage[$file])) {
                $this->functionCoverage[$file] = $functions;
                $this->functionCoverageSorted  = false;

                continue;
            }

            foreach ($functions as $functionName => $functionData) {
                if (isset($this->functionCoverage[$file][$functionName])) {
                    $this->initPreviouslySeenFunction($file, $functionName, $functionData);
                } else {
                    $this->initPreviouslyUnseenFunction($file, $functionName, $functionData);
                }
            }
        }
    }

    /**
     * Data for a function or method that was seeded from static analysis is replaced by data
     * for that function or method that was collected by a driver: data for a function or method
     * that was seeded from static analysis on this side is removed when the other side has data
     * for it that was collected by a driver, and data for a function or method that was seeded
     * from static analysis on the other side is not merged when this side has data for it that
     * was collected by a driver.
     *
     * @param non-empty-string                                             $file
     * @param array<positive-int, null|array<TestIndexType, positive-int>> $fileCoverage    this side's data for the file
     * @param array<positive-int, null|array<TestIndexType, positive-int>> $lines           the other side's data for the file
     * @param list<array<positive-int, true>>                              $seededCodeUnits the other side's functions and methods that were seeded from static analysis
     *
     * @return array<positive-int, null|array<TestIndexType, positive-int>> the other side's data for the file that is to be merged
     */
    private function withoutCodeUnitsSeededFromStaticAnalysisThatWereReportedByDriver(string $file, array &$fileCoverage, array $lines, array $seededCodeUnits): array
    {
        $linesSeededOnOtherSide = $this->linesOf($seededCodeUnits);
        $seededOnThisSide       = [];

        foreach ($this->codeUnitsSeededFromStaticAnalysis[$file] ?? [] as $codeUnit) {
            if (!$this->hasDataCollectedByDriverForCodeUnit($codeUnit, $lines, $linesSeededOnOtherSide)) {
                $seededOnThisSide[] = $codeUnit;

                continue;
            }

            foreach (array_keys($codeUnit) as $line) {
                unset($fileCoverage[$line]);
            }
        }

        $linesSeededOnThisSide = $this->linesOf($seededOnThisSide);

        foreach ($seededCodeUnits as $codeUnit) {
            if ($this->hasDataCollectedByDriverForCodeUnit($codeUnit, $fileCoverage, $linesSeededOnThisSide)) {
                $lines = array_diff_key($lines, $codeUnit);

                continue;
            }

            $seededLines = array_diff_key($codeUnit, $linesSeededOnThisSide);

            if ($seededLines !== []) {
                $seededOnThisSide[] = $seededLines;
            }
        }

        $this->setCodeUnitsSeededFromStaticAnalysis($file, $seededOnThisSide);

        return $lines;
    }

    /**
     * @param array<positive-int, true>  $codeUnit
     * @param array<positive-int, mixed> $lines
     * @param array<positive-int, true>  $seededLines
     */
    private function hasDataCollectedByDriverForCodeUnit(array $codeUnit, array $lines, array $seededLines): bool
    {
        foreach (array_keys($codeUnit) as $line) {
            if (array_key_exists($line, $lines) && !isset($seededLines[$line])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-string         $file
     * @param array<positive-int, int> $lines
     */
    private function forgetCodeUnitsSeededFromStaticAnalysisThatWereExecuted(string $file, array $lines): void
    {
        $notExecuted = [];

        foreach ($this->codeUnitsSeededFromStaticAnalysis[$file] ?? [] as $codeUnit) {
            foreach (array_keys($codeUnit) as $line) {
                if (isset($lines[$line]) && $lines[$line] >= Driver::LINE_EXECUTED) {
                    continue 2;
                }
            }

            $notExecuted[] = $codeUnit;
        }

        $this->setCodeUnitsSeededFromStaticAnalysis($file, $notExecuted);
    }

    /**
     * @param non-empty-string                $file
     * @param list<array<positive-int, true>> $codeUnits
     */
    private function setCodeUnitsSeededFromStaticAnalysis(string $file, array $codeUnits): void
    {
        if ($codeUnits === []) {
            unset($this->codeUnitsSeededFromStaticAnalysis[$file]);

            return;
        }

        $this->codeUnitsSeededFromStaticAnalysis[$file] = $codeUnits;
    }

    /**
     * @param list<array<positive-int, true>> $codeUnits
     *
     * @return array<positive-int, true>
     */
    private function linesOf(array $codeUnits): array
    {
        $lines = [];

        foreach ($codeUnits as $codeUnit) {
            $lines += $codeUnit;
        }

        return $lines;
    }

    private function sortLineCoverage(): void
    {
        if (!$this->lineCoverageSorted) {
            ksort($this->lineCoverage);

            $this->lineCoverageSorted = true;
        }
    }

    /**
     * @param TestIdType $testCaseId
     *
     * @return TestIndexType
     */
    private function testIndex(string $testCaseId): int
    {
        if (!isset($this->testIdToIndex[$testCaseId])) {
            $this->testIdToIndex[$testCaseId] = $this->nextTestIndex;
            $this->nextTestIndex++;
        }

        return $this->testIdToIndex[$testCaseId];
    }

    /**
     * The test indexes of another ProcessedCodeCoverageData object are meaningless in the context
     * of this object: the same index may refer to a different test case id. This method interns
     * the other object's test case ids into this object's index table and returns the other
     * object's line and function coverage with all test indexes translated accordingly. When both
     * objects agree on the numbering the data is returned as-is.
     *
     * @return array{0: LineCoverageType, 1: FunctionCoverageType}
     */
    private function withTestIndexesRemappedToThisObject(self $newData): array
    {
        $remap           = [];
        $remapIsIdentity = true;

        foreach ($newData->testIdToIndex as $testId => $index) {
            $remap[$index] = $this->testIndex($testId);

            if ($remap[$index] !== $index) {
                $remapIsIdentity = false;
            }
        }

        if ($remapIsIdentity) {
            return [$newData->lineCoverage, $newData->functionCoverage];
        }

        $lineCoverage = $newData->lineCoverage;

        foreach ($lineCoverage as $file => $lines) {
            foreach ($lines as $line => $data) {
                if ($data === null || $data === []) {
                    continue;
                }

                $lineCoverage[$file][$line] = HitMap::withRemappedTestIndexes($data, $remap);
            }
        }

        $functionCoverage = $newData->functionCoverage;

        foreach ($functionCoverage as $file => $functions) {
            foreach ($functions as $functionName => $functionData) {
                $functionCoverage[$file][$functionName] = $functionData->withRemappedTestIndexes($remap);
            }
        }

        return [$lineCoverage, $functionCoverage];
    }

    /**
     * For a function we have never seen before, copy all data over and simply init the 'hit' array.
     *
     * @param non-empty-string                                      $file
     * @param non-empty-string                                      $functionName
     * @param ProcessedFunctionCoverageData|RawFunctionCoverageType $functionData
     */
    private function initPreviouslyUnseenFunction(string $file, string $functionName, array|ProcessedFunctionCoverageData $functionData): void
    {
        if (is_array($functionData)) {
            $functionData = ProcessedFunctionCoverageData::fromXdebugCoverage($functionData);
        }

        if (!isset($this->functionCoverage[$file])) {
            $this->functionCoverageSorted = false;
        }

        $this->functionCoverage[$file][$functionName] = $functionData;
    }

    /**
     * For a function we have seen before, only copy over and init the 'hit' array for any unseen branches and paths.
     * Techniques such as mocking and where the contents of a file are different vary during tests (e.g. compiling
     * containers) mean that the functions inside a file cannot be relied upon to be static.
     *
     * @param non-empty-string                                      $file
     * @param non-empty-string                                      $functionName
     * @param ProcessedFunctionCoverageData|RawFunctionCoverageType $functionData
     */
    private function initPreviouslySeenFunction(string $file, string $functionName, array|ProcessedFunctionCoverageData $functionData): void
    {
        if (is_array($functionData)) {
            $functionData = ProcessedFunctionCoverageData::fromXdebugCoverage($functionData);
        }

        $existing = $this->functionCoverage[$file][$functionName] ?? null;

        if ($existing !== null) {
            $this->functionCoverage[$file][$functionName] = $existing->merge($functionData);
        }
    }
}
