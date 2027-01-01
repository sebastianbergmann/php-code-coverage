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

use const T_START_HEREDOC;
use function array_diff_key;
use function array_intersect_key;
use function array_is_list;
use function array_map;
use function assert;
use function explode;
use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function str_contains;
use function str_ends_with;
use function strpos;
use function substr;
use function token_get_all;
use function trim;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\StaticAnalysis\FileAnalyser;

/**
 * The types defined here are the contract for the raw code coverage data
 * that drivers must produce.
 *
 * Line coverage (LinesCoverageType) maps line numbers to Driver::LINE_NOT_EXECUTABLE (-2),
 * Driver::LINE_NOT_EXECUTED (-1), or a value >= Driver::LINE_EXECUTED (1). Drivers whose
 * collectsHitCounts() method returns true report how often a line was executed; other
 * drivers report 1 for "executed at least once".
 *
 * The hit value of a branch or path is Driver::BRANCH_NOT_HIT (0) or a value >=
 * Driver::BRANCH_HIT (1), the number of times the branch or path was traversed. It is an
 * exact traversal count only when collectsHitCounts() returns true.
 *
 * Function coverage (FunctionsCoverageType) is keyed "Namespace\Class->method" for
 * methods, "Namespace\function" for functions, and "{main}" for code that is not part of
 * a function or method.
 *
 * op_start and op_end of a branch are opcode indexes for drivers with opcode granularity;
 * drivers without it fill in 0 for both. Consumers must not assign meaning to these
 * values beyond identity and ordering.
 *
 * out and out_hit of a branch describe the edges to successor branches: out lists the
 * successors, out_hit is keyed like out and tells for each edge whether it was taken (> 0)
 * or not (0) during the run the data is from. The successor Driver::BRANCH_EXIT is the
 * exit of the function, the edge that leads to it is not reported as taken. They are
 * optional for drivers that do not model a branch graph: empty arrays are valid, reports
 * that render a control flow graph degrade gracefully.
 *
 * source of a branch describes the branch in terms of the source code, for drivers that
 * know it: start and end are the byte offsets into the file of the first byte of the code
 * that the branch belongs to (the condition of an if statement, for instance) and of the
 * first byte after it; outcome names what the branch stands for ("true" or "false", for
 * instance). The key is optional: reports describe a branch without it by its lines.
 * Branches of the same file with the same start and end are the outcomes of one decision.
 *
 * line_start <= line_end is an invariant of BranchCoverageType. Xdebug reports loop
 * back-edge branches with line_start > line_end; fromXdebugWithPathCoverage(),
 * fromXdebugWithBranchCoverage(), and fromLineAndBranchCoverage() normalize them, so
 * consumers do not have to.
 *
 * Xdebug reports two ways not to execute the body of a foreach loop, one of which
 * cannot be taken when an array is iterated; fromXdebugWithPathCoverage() and
 * fromXdebugWithBranchCoverage() replace them with one (see ForeachLoopNormalizer).
 *
 * The stripping of the trait method suffix that Xdebug appends to function keys
 * ("Foo->bar{trait-method:...}") happens in fromXdebugWithPathCoverage() and
 * fromXdebugWithBranchCoverage() and is not part of this contract: data passed to
 * fromLineAndBranchCoverage() must already use canonical function keys.
 *
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @phpstan-type LinesCoverageType array<positive-int, int>
 * @phpstan-type BranchSourceType array{
 *     start: non-negative-int,
 *     end: non-negative-int,
 *     outcome: non-empty-string,
 * }
 * @phpstan-type BranchCoverageType array{
 *     op_start: int,
 *     op_end: int,
 *     line_start: int,
 *     line_end: int,
 *     hit: int,
 *     out: array<int, int>,
 *     out_hit: array<int, non-negative-int>,
 *     source?: BranchSourceType,
 * }
 * @phpstan-type PathCoverageType array{
 *     path: array<int, int>,
 *     hit: int,
 * }
 * @phpstan-type FunctionCoverageType array{
 *     branches: array<int, BranchCoverageType>,
 *     paths: array<int, PathCoverageType>,
 * }
 * @phpstan-type FunctionsCoverageType array<non-empty-string, FunctionCoverageType>
 * @phpstan-type PathAndBranchesCoverageType array{
 *     lines: LinesCoverageType,
 *     functions: FunctionsCoverageType,
 * }
 * @phpstan-type CodeCoverageWithoutPathCoverageType array<non-empty-string, LinesCoverageType>
 * @phpstan-type CodeCoverageWithPathCoverageType array<non-empty-string, PathAndBranchesCoverageType>
 */
final class RawCodeCoverageData
{
    /**
     * @var array<string, array<int>>
     */
    private static array $emptyLineCache = [];

    /**
     * @var CodeCoverageWithoutPathCoverageType
     */
    private array $lineCoverage;

    /**
     * @var array<non-empty-string, FunctionsCoverageType>
     */
    private array $functionCoverage;

    /**
     * @param CodeCoverageWithoutPathCoverageType $rawCoverage
     */
    public static function fromLineCoverage(array $rawCoverage): self
    {
        return new self($rawCoverage, []);
    }

    /**
     * @param CodeCoverageWithPathCoverageType $rawCoverage
     */
    public static function fromXdebugWithPathCoverage(array $rawCoverage): self
    {
        [$lineCoverage, $functionCoverage] = self::processXdebugPathAndBranchCoverage($rawCoverage, true);

        return new self($lineCoverage, $functionCoverage);
    }

    /**
     * Xdebug has no mode that collects branch coverage without also collecting
     * path coverage. When only branch coverage was requested, the path coverage
     * information that Xdebug reports along with it is discarded here.
     *
     * @param CodeCoverageWithPathCoverageType $rawCoverage
     */
    public static function fromXdebugWithBranchCoverage(array $rawCoverage): self
    {
        [$lineCoverage, $functionCoverage] = self::processXdebugPathAndBranchCoverage($rawCoverage, false);

        return new self($lineCoverage, $functionCoverage);
    }

    /**
     * @param CodeCoverageWithoutPathCoverageType            $lineCoverage
     * @param array<non-empty-string, FunctionsCoverageType> $functionCoverage
     */
    public static function fromLineAndBranchCoverage(array $lineCoverage, array $functionCoverage): self
    {
        // Producers may pass Xdebug-shaped loop back-edge branches with
        // line_start > line_end; establish the line_start <= line_end
        // invariant that the line-based filtering relies on
        foreach ($functionCoverage as $file => $functions) {
            foreach ($functions as $functionKey => $functionData) {
                $normalized = false;

                foreach ($functionData['branches'] as $branchId => $branch) {
                    if ($branch['line_start'] > $branch['line_end']) {
                        $lineStart            = $branch['line_start'];
                        $branch['line_start'] = $branch['line_end'];
                        $branch['line_end']   = $lineStart;

                        $functionData['branches'][$branchId] = $branch;
                        $normalized                          = true;
                    }
                }

                if ($normalized) {
                    $functionCoverage[$file][$functionKey] = $functionData;
                }
            }
        }

        return new self($lineCoverage, $functionCoverage);
    }

    /**
     * @param non-empty-string $filename
     */
    public static function fromUncoveredFile(string $filename, FileAnalyser $analyser): self
    {
        $analysisResult = $analyser->analyse($filename);

        $lineCoverage = array_map(
            static fn (): int => Driver::LINE_NOT_EXECUTED,
            $analysisResult->executableLines(),
        );

        foreach ($analysisResult->deadLines() as $line => $_) {
            $lineCoverage[$line] = Driver::LINE_NOT_EXECUTABLE;
        }

        return new self([$filename => $lineCoverage], []);
    }

    /**
     * @param CodeCoverageWithoutPathCoverageType            $lineCoverage
     * @param array<non-empty-string, FunctionsCoverageType> $functionCoverage
     */
    private function __construct(array $lineCoverage, array $functionCoverage)
    {
        $this->lineCoverage     = $lineCoverage;
        $this->functionCoverage = $functionCoverage;
    }

    public function clear(): void
    {
        $this->lineCoverage = $this->functionCoverage = [];
    }

    /**
     * @return CodeCoverageWithoutPathCoverageType
     */
    public function lineCoverage(): array
    {
        return $this->lineCoverage;
    }

    /**
     * @return array<non-empty-string, FunctionsCoverageType>
     */
    public function functionCoverage(): array
    {
        return $this->functionCoverage;
    }

    public function removeCoverageDataForFile(string $filename): void
    {
        unset($this->lineCoverage[$filename], $this->functionCoverage[$filename]);
    }

    /**
     * @param array<positive-int, mixed> $lines keyed by line number
     */
    public function keepLineCoverageDataOnlyForLines(string $filename, array $lines): void
    {
        // A non-empty list means the caller passed line numbers as values,
        // the contract of this method before version 14.3 of this library
        assert($lines === [] || !array_is_list($lines));

        if (!isset($this->lineCoverage[$filename])) {
            return;
        }

        $this->lineCoverage[$filename] = array_intersect_key(
            $this->lineCoverage[$filename],
            $lines,
        );
    }

    /**
     * @param non-empty-string           $filename
     * @param array<positive-int, mixed> $lines    keyed by line number
     */
    public function addMissingExecutableLines(string $filename, array $lines): void
    {
        if (!isset($this->lineCoverage[$filename])) {
            return;
        }

        foreach ($lines as $line => $_) {
            if (!isset($this->lineCoverage[$filename][$line])) {
                $this->lineCoverage[$filename][$line] = Driver::LINE_NOT_EXECUTED;
            }
        }
    }

    /**
     * @param non-empty-string          $filename
     * @param array<positive-int, true> $lines
     */
    public function markLinesAsNotExecutable(string $filename, array $lines): void
    {
        if (!isset($this->lineCoverage[$filename])) {
            return;
        }

        foreach ($lines as $line => $_) {
            $this->lineCoverage[$filename][$line] = Driver::LINE_NOT_EXECUTABLE;
        }
    }

    /**
     * A line that is the only line of its branch is not changed: it may be
     * left out of the map (see AnalysisResult::executableLinesOfMultiLineBranches()).
     *
     * A line that was reported as not executed has the status of its branch, too,
     * unless $keepLinesReportedAsNotExecuted is true.
     *
     * @param non-empty-string         $filename
     * @param array<positive-int, int> $linesToBranchMap
     */
    public function markExecutableLineByBranch(string $filename, array $linesToBranchMap, bool $keepLinesReportedAsNotExecuted = false): void
    {
        if ($linesToBranchMap === [] || !isset($this->lineCoverage[$filename])) {
            return;
        }

        $lineCoverage = $this->lineCoverage[$filename];

        // All lines of a branch share the status of the first line of that
        // branch that was executed. When no line of a branch was executed,
        // they share the status of the last line of that branch, which is
        // the status the lines before it were overwritten with.
        $statusByBranch = [];

        foreach ($lineCoverage as $line => $lineStatus) {
            if (!isset($linesToBranchMap[$line])) {
                continue;
            }

            $branch = $linesToBranchMap[$line];
            $status = $statusByBranch[$branch] ?? null;

            if ($status !== null && $status >= Driver::LINE_EXECUTED) {
                continue;
            }

            $statusByBranch[$branch] = $lineStatus;
        }

        foreach ($linesToBranchMap as $line => $branch) {
            if (!isset($statusByBranch[$branch])) {
                continue;
            }

            $status = $lineCoverage[$line] ?? null;

            // A line that was executed keeps its own hit count; propagating
            // another line's count would discard real data of drivers that
            // collect hit counts
            if ($status !== null && $status >= Driver::LINE_EXECUTED) {
                continue;
            }

            if ($keepLinesReportedAsNotExecuted && $status === Driver::LINE_NOT_EXECUTED) {
                continue;
            }

            $lineCoverage[$line] = $statusByBranch[$branch];
        }

        $this->lineCoverage[$filename] = $lineCoverage;
    }

    /**
     * @param array<positive-int, mixed> $lines keyed by line number
     */
    public function keepFunctionCoverageDataOnlyForLines(string $filename, array $lines): void
    {
        // A non-empty list means the caller passed line numbers as values,
        // the contract of this method before version 14.3 of this library
        assert($lines === [] || !array_is_list($lines));

        if (!isset($this->functionCoverage[$filename])) {
            return;
        }

        foreach ($this->functionCoverage[$filename] as $functionName => $functionData) {
            foreach ($functionData['branches'] as $branchId => $branch) {
                if ($this->branchIsConfinedToLines($branch, $lines)) {
                    continue;
                }

                $this->removeBranchAndDependentPaths($filename, $functionName, $branchId, $functionData);
            }
        }
    }

    /**
     * @param array<int, mixed> $lines keyed by line number
     */
    public function removeCoverageDataForLines(string $filename, array $lines): void
    {
        // A non-empty list means the caller passed line numbers as values,
        // the contract of this method before version 14.3 of this library
        assert($lines === [] || !array_is_list($lines));

        if ($lines === []) {
            return;
        }

        if (!isset($this->lineCoverage[$filename])) {
            return;
        }

        $this->lineCoverage[$filename] = array_diff_key(
            $this->lineCoverage[$filename],
            $lines,
        );

        if (isset($this->functionCoverage[$filename])) {
            foreach ($this->functionCoverage[$filename] as $functionName => $functionData) {
                foreach ($functionData['branches'] as $branchId => $branch) {
                    if (!$this->branchTouchesLines($branch, $lines)) {
                        continue;
                    }

                    $this->removeBranchAndDependentPaths($filename, $functionName, $branchId, $functionData);
                }
            }
        }
    }

    /**
     * At the end of a file, the PHP interpreter always sees an implicit return. Where this occurs in a file that has
     * e.g. a class definition, that line cannot be invoked from a test and results in confusing coverage. This engine
     * implementation detail therefore needs to be masked which is done here by simply ensuring that all empty lines
     * are skipped over for coverage purposes.
     *
     * The empty line that follows the opening line of a heredoc or nowdoc is not skipped: PHP attributes the heredoc
     * or nowdoc to that line, and with it the code of the statement that is compiled after it (the return of
     * return <<<'TEXT', for instance). That line may be the only line that a driver reports for the statement.
     *
     * @see https://github.com/sebastianbergmann/php-code-coverage/issues/799
     */
    public function skipEmptyLines(): void
    {
        foreach ($this->lineCoverage as $filename => $coverage) {
            foreach ($this->getEmptyLinesForFile($filename) as $emptyLine) {
                unset($this->lineCoverage[$filename][$emptyLine]);
            }
        }
    }

    /**
     * @param BranchCoverageType $branch
     * @param array<int, mixed>  $lines  keyed by line number
     */
    private function branchIsConfinedToLines(array $branch, array $lines): bool
    {
        for ($line = $branch['line_start']; $line <= $branch['line_end']; $line++) {
            if (!isset($lines[$line])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param BranchCoverageType $branch
     * @param array<int, mixed>  $lines  keyed by line number
     */
    private function branchTouchesLines(array $branch, array $lines): bool
    {
        for ($line = $branch['line_start']; $line <= $branch['line_end']; $line++) {
            if (isset($lines[$line])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes a branch and every path that traverses it.
     *
     * @param non-empty-string     $functionName
     * @param FunctionCoverageType $functionData the snapshot whose paths are searched for the branch
     */
    private function removeBranchAndDependentPaths(string $filename, string $functionName, int $branchId, array $functionData): void
    {
        unset($this->functionCoverage[$filename][$functionName]['branches'][$branchId]);

        foreach ($functionData['paths'] as $pathId => $path) {
            if (in_array($branchId, $path['path'], true)) {
                unset($this->functionCoverage[$filename][$functionName]['paths'][$pathId]);
            }
        }
    }

    /**
     * @return array<int>
     */
    private function getEmptyLinesForFile(string $filename): array
    {
        if (!isset(self::$emptyLineCache[$filename])) {
            self::$emptyLineCache[$filename] = [];

            $sourceCode = false;

            if (is_file($filename)) {
                $sourceCode = file_get_contents($filename);
            }

            if ($sourceCode !== false) {
                $sourceLines                                 = explode("\n", $sourceCode);
                $linesThatFollowOpeningLineOfHeredocOrNowdoc = $this->linesThatFollowOpeningLineOfHeredocOrNowdoc($sourceCode);

                foreach ($sourceLines as $line => $source) {
                    if (trim($source) === '' && !isset($linesThatFollowOpeningLineOfHeredocOrNowdoc[$line + 1])) {
                        self::$emptyLineCache[$filename][] = ($line + 1);
                    }
                }
            }
        }

        return self::$emptyLineCache[$filename];
    }

    /**
     * Only source code that contains the token that opens a heredoc or nowdoc is tokenized.
     *
     * @return array<int, true>
     */
    private function linesThatFollowOpeningLineOfHeredocOrNowdoc(string $sourceCode): array
    {
        if (!str_contains($sourceCode, '<<<')) {
            return [];
        }

        $lines = [];

        foreach (token_get_all($sourceCode) as $token) {
            if (is_array($token) && $token[0] === T_START_HEREDOC) {
                $lines[$token[2] + 1] = true;
            }
        }

        return $lines;
    }

    /**
     * @param CodeCoverageWithPathCoverageType $rawCoverage
     *
     * @return array{CodeCoverageWithoutPathCoverageType, array<non-empty-string, FunctionsCoverageType>}
     */
    private static function processXdebugPathAndBranchCoverage(array $rawCoverage, bool $keepPaths): array
    {
        $lineCoverage          = [];
        $functionCoverage      = [];
        $foreachLoopNormalizer = new ForeachLoopNormalizer;

        foreach ($rawCoverage as $file => $fileCoverageData) {
            // Xdebug annotates the function name of traits, strip that off
            foreach ($fileCoverageData['functions'] as $existingKey => $data) {
                $position = strpos($existingKey, '{trait-method:');

                if ($position === false || $position === 0 || !str_ends_with($existingKey, '}')) {
                    continue;
                }

                $fileCoverageData['functions'][substr($existingKey, 0, $position)] = $data;

                unset($fileCoverageData['functions'][$existingKey]);
            }

            // Xdebug reports loop back-edge branches with line_start > line_end
            foreach ($fileCoverageData['functions'] as $functionKey => $functionData) {
                foreach ($functionData['branches'] as $branchId => $branch) {
                    if ($branch['line_start'] > $branch['line_end']) {
                        $lineStart            = $branch['line_start'];
                        $branch['line_start'] = $branch['line_end'];
                        $branch['line_end']   = $lineStart;

                        $functionData['branches'][$branchId] = $branch;
                    }
                }

                if (!$keepPaths) {
                    $functionData['paths'] = [];
                }

                $fileCoverageData['functions'][$functionKey] = $foreachLoopNormalizer->normalize($functionData);
            }

            $lineCoverage[$file]     = $fileCoverageData['lines'];
            $functionCoverage[$file] = $fileCoverageData['functions'];
        }

        return [$lineCoverage, $functionCoverage];
    }
}
