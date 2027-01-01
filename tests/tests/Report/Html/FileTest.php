<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Report\Html;

use const DIRECTORY_SEPARATOR;
use const ENT_COMPAT;
use function file_get_contents;
use function htmlspecialchars;
use function is_dir;
use function mkdir;
use function rmdir;
use function strpos;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\Data\ProcessedBranchCoverageData;
use SebastianBergmann\CodeCoverage\Data\ProcessedFunctionCoverageData;
use SebastianBergmann\CodeCoverage\FileCouldNotBeWrittenException;
use SebastianBergmann\CodeCoverage\Node\Directory as DirectoryNode;
use SebastianBergmann\CodeCoverage\Node\File as FileNode;
use SebastianBergmann\CodeCoverage\Report\Thresholds;
use SebastianBergmann\CodeCoverage\StaticAnalysis\AnalysisResult;
use SebastianBergmann\CodeCoverage\StaticAnalysis\LinesOfCode;
use SebastianBergmann\CodeCoverage\StaticAnalysis\SourceLines;
use SplFileInfo;

#[CoversClass(File::class)]
#[Small]
final class FileTest extends TestCase
{
    private string $directory;

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string, ?array<non-negative-int, positive-int>}>
     */
    public static function statementProvider(): array
    {
        return [
            'statement that was executed by small test'            => ['covered-by-small-tests', [0 => 1]],
            'statement that was executed by medium test'           => ['covered-by-medium-tests', [1 => 1]],
            'statement that was executed by large test'            => ['covered-by-large-tests', [2 => 1]],
            'statement that was executed by medium and small test' => ['covered-by-small-tests', [1 => 1, 0 => 1]],
            'statement that was executed by large and medium test' => ['covered-by-medium-tests', [2 => 1, 1 => 1]],
            'statement that was not executed'                      => ['danger', []],
            'statement that cannot be executed'                    => ['warning', null],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{non-empty-string, non-negative-int}>
     */
    public static function manyOutcomesProvider(): array
    {
        return [
            'all outcomes were taken'     => ['branch-hit', 9],
            'not all outcomes were taken' => ['branch-miss', 8],
        ];
    }

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('php-code-coverage-html-file-test-', true);

        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (new FilesystemIterator($this->directory) as $fileInfo) {
            if (!$fileInfo instanceof SplFileInfo) {
                continue; // @codeCoverageIgnore
            }

            if ($fileInfo->isDir()) {
                rmdir($fileInfo->getPathname());

                continue;
            }

            unlink($fileInfo->getPathname());
        }

        rmdir($this->directory);
    }

    /**
     * Lines 13 and 14 are one statement of which only line 13 is executable.
     *
     * @param non-empty-string                       $expected
     * @param ?array<non-negative-int, positive-int> $tests
     */
    #[DataProvider('statementProvider')]
    #[TestDox('Shows line that is not executable like the statement it belongs to: $_dataName')]
    public function testShowsLineThatIsNotExecutableLikeTheStatementItBelongsTo(string $expected, ?array $tests): void
    {
        $this->renderer(false, false)->render(
            $this->fileWithStatements([13 => $tests], [13 => 1, 14 => 1]),
            $this->target(),
        );

        $html = file_get_contents($this->target() . '.html');

        $this->assertNotFalse($html);

        $this->assertStringContainsString(
            '<tr class="' . $expected . '"><td class="line-number"><a id="14" href="#14">14</a></td><td class="hit-count"></td>',
            $html,
        );
    }

    public function testDoesNotShowLineThatIsNotExecutableLikeAnotherStatement(): void
    {
        $this->renderer(false, false)->render(
            $this->fileWithStatements([13 => []], [13 => 1, 14 => 2]),
            $this->target(),
        );

        $html = file_get_contents($this->target() . '.html');

        $this->assertNotFalse($html);

        $this->assertStringContainsString('<tr class="danger"><td class="line-number"><a id="13"', $html);
        $this->assertStringContainsString('<tr><td class="line-number"><a id="14"', $html);
    }

    public function testRendersViewForLineCoverageOnlyWhenBranchCoverageIsNotAvailable(): void
    {
        $this->renderer(false, false)->render($this->file(), $this->target());

        $this->assertFileExists($this->target() . '.html');
        $this->assertFileDoesNotExist($this->target() . '_branch.html');
        $this->assertFileDoesNotExist($this->target() . '_path.html');
    }

    public function testCannotRenderViewForLineCoverageToFileThatCannotBeWritten(): void
    {
        mkdir($this->target() . '.html');

        $this->expectException(FileCouldNotBeWrittenException::class);

        $this->renderer(true, true)->render($this->file(), $this->target());
    }

    public function testCannotRenderViewForBranchCoverageToFileThatCannotBeWritten(): void
    {
        mkdir($this->target() . '_branch.html');

        try {
            $this->renderer(true, true)->render($this->file(), $this->target());
        } catch (FileCouldNotBeWrittenException) {
            $this->assertFileExists($this->target() . '.html');
            $this->assertFileDoesNotExist($this->target() . '_path.html');

            return;
        }

        $this->fail('Expected exception was not thrown');
    }

    public function testCannotRenderViewForPathCoverageToFileThatCannotBeWritten(): void
    {
        mkdir($this->target() . '_path.html');

        try {
            $this->renderer(true, true)->render($this->file(), $this->target());
        } catch (FileCouldNotBeWrittenException) {
            $this->assertFileExists($this->target() . '.html');
            $this->assertFileExists($this->target() . '_branch.html');
            $this->assertTrue(is_dir($this->target() . '_path.html'));

            return;
        }

        $this->fail('Expected exception was not thrown');
    }

    /**
     * The branch of BankAccount::setBalance() that ends with the decision on
     * line 13 has two edges that lead out of it, but it is not known for
     * either of them whether it was taken.
     */
    public function testDoesNotRenderMarkersForDecisionOfWhichNoOutcomeIsKnown(): void
    {
        $file = $this->file(
            [
                'BankAccount->setBalance' => new ProcessedFunctionCoverageData(
                    [
                        0 => new ProcessedBranchCoverageData(0, 4, 11, 13, [0 => 1], [0 => 1, 1 => 2], []),
                        1 => new ProcessedBranchCoverageData(5, 8, 14, 14, [0 => 1], [], []),
                        2 => new ProcessedBranchCoverageData(9, 13, 16, 16, [], [], []),
                    ],
                    [],
                ),
            ],
        );

        $this->renderer(true, false)->render($file, $this->target());

        $branch = file_get_contents($this->target() . '_branch.html');

        $this->assertNotFalse($branch);

        $this->assertStringContainsString(
            '<a id="13" href="#13">13</a></td><td class="hit-count"></td>',
            $branch,
        );

        $this->assertStringNotContainsString('class="branch-markers', $branch);

        $this->assertStringContainsString(
            htmlspecialchars(
                '<p class="popover-heading">Outcomes of branch #1</p>' .
                '<ul class="branch-outcomes">' .
                '<li><span class="branch-unknown" aria-hidden="true">&ndash;</span> <a href="#14">#2 (L14)</a>: not reported</li>' .
                '<li><span class="branch-unknown" aria-hidden="true">&ndash;</span> <a href="#16">#3 (L16)</a>: not reported</li>' .
                '</ul>',
                ENT_COMPAT,
            ),
            $branch,
        );
    }

    /**
     * The driver described the two branches of BankAccount::setBalance() as
     * the outcomes of the condition on line 13: it was true, but never false.
     */
    public function testRendersOutcomesOfDecisionThatTheDriverDescribedInTermsOfTheSourceCode(): void
    {
        $source = file_get_contents(TEST_FILES_PATH . 'BankAccount.php');

        $this->assertIsString($source);

        $start = strpos($source, '$balance >= 0');

        $this->assertIsInt($start);

        $file = $this->file(
            [
                'BankAccount->setBalance' => new ProcessedFunctionCoverageData(
                    [
                        2 => new ProcessedBranchCoverageData(0, 0, 13, 13, [0 => 1], [], [], ['start' => $start, 'end' => $start + 13, 'outcome' => 'true']),
                        3 => new ProcessedBranchCoverageData(0, 0, 13, 13, [], [], [], ['start' => $start, 'end' => $start + 13, 'outcome' => 'false']),
                        4 => new ProcessedBranchCoverageData(0, 0, 14, 14, [0 => 1], [], []),
                    ],
                    [],
                ),
            ],
        );

        $this->renderer(true, false)->render($file, $this->target());

        $branch = file_get_contents($this->target() . '_branch.html');

        $this->assertNotFalse($branch);

        // the markers next to the line
        $this->assertStringContainsString(
            '<span class="branch-markers">' .
            '<span class="branch-hit" aria-hidden="true" title="$balance &gt;= 0: true: taken">&bull;</span>' .
            '<span class="branch-miss" aria-hidden="true" title="$balance &gt;= 0: false: not taken">&#9702;</span>' .
            '</span><span class="visually-hidden">1 of 2 outcomes taken</span>',
            $branch,
        );

        // the popover of the line
        $this->assertStringContainsString(
            htmlspecialchars(
                '<p class="popover-heading">Outcomes of <code>$balance &gt;= 0</code></p>' .
                '<ul class="branch-outcomes">' .
                '<li><span class="branch-hit" aria-hidden="true">&bull;</span> true: taken</li>' .
                '<li><span class="branch-miss" aria-hidden="true">&#9702;</span> false: not taken</li>' .
                '</ul>' .
                '<p class="popover-heading">Tests</p>',
                ENT_COMPAT,
            ),
            $branch,
        );

        // the "Branches" section
        $this->assertStringContainsString('<th>Lines</th><th>Outcome</th><th>Status</th>', $branch);
        $this->assertStringContainsString('<td><a href="#13">L13</a></td><td><code>$balance &gt;= 0</code>: true</td><td>Covered</td>', $branch);
        $this->assertStringContainsString('<td><a href="#13">L13</a></td><td><code>$balance &gt;= 0</code>: false</td><td>Not covered</td>', $branch);
        $this->assertStringContainsString('<td><a href="#14">L14</a></td><td>&mdash;</td><td>Covered</td>', $branch);
    }

    /**
     * The condition on line 13 is made up to have nine outcomes: this is more
     * than what is shown with one marker for each outcome.
     *
     * @param non-empty-string $expectedClass
     * @param non-negative-int $taken
     */
    #[DataProvider('manyOutcomesProvider')]
    public function testCountsOutcomesOfDecisionWithManyOutcomesThatTheDriverDescribedInTermsOfTheSourceCode(string $expectedClass, int $taken): void
    {
        $source = file_get_contents(TEST_FILES_PATH . 'BankAccount.php');

        $this->assertIsString($source);

        $start = strpos($source, '$balance >= 0');

        $this->assertIsInt($start);

        $branches = [];

        for ($branchId = 0; $branchId < 9; $branchId++) {
            $hit = [];

            if ($branchId < $taken) {
                $hit = [0 => 1];
            }

            $branches[$branchId] = new ProcessedBranchCoverageData(0, 0, 13, 13, $hit, [], [], ['start' => $start, 'end' => $start + 13, 'outcome' => 'outcome ' . $branchId]);
        }

        $file = $this->file(['BankAccount->setBalance' => new ProcessedFunctionCoverageData($branches, [])]);

        $this->renderer(true, false)->render($file, $this->target());

        $branch = file_get_contents($this->target() . '_branch.html');

        $this->assertNotFalse($branch);

        $this->assertStringContainsString(
            '<a id="13" href="#13">13</a></td><td class="hit-count">' .
            '<span class="branch-markers ' . $expectedClass . '" aria-hidden="true">' . $taken . '/9</span>' .
            '<span class="visually-hidden">' . $taken . ' of 9 outcomes taken</span></td>',
            $branch,
        );
    }

    public function testDoesNotRenderAnOutcomeColumnWhenTheDriverDescribedNoBranchInTermsOfTheSourceCode(): void
    {
        $file = $this->file(
            [
                'BankAccount->setBalance' => new ProcessedFunctionCoverageData(
                    [
                        0 => new ProcessedBranchCoverageData(0, 4, 11, 13, [0 => 1], [], []),
                    ],
                    [],
                ),
            ],
        );

        $this->renderer(true, false)->render($file, $this->target());

        $branch = file_get_contents($this->target() . '_branch.html');

        $this->assertNotFalse($branch);
        $this->assertStringContainsString('<th>Lines</th><th>Status</th>', $branch);
        $this->assertStringNotContainsString('<th>Outcome</th>', $branch);
    }

    private function renderer(bool $hasBranchCoverage, bool $hasPathCoverage): File
    {
        return new File(
            __DIR__ . '/../../../../src/Report/Html/Renderer/Template/',
            'test-generator',
            'Jan 1 00:00:00 UTC 2026',
            Thresholds::default(),
            $hasBranchCoverage,
            $hasPathCoverage,
        );
    }

    private function target(): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . 'BankAccount.php';
    }

    /**
     * @param array<positive-int, ?array<non-negative-int, positive-int>> $lineCoverage
     * @param array<positive-int, int>                                    $linesOfStatements
     */
    private function fileWithStatements(array $lineCoverage, array $linesOfStatements): FileNode
    {
        return new FileNode(
            'BankAccount.php',
            new DirectoryNode(TEST_FILES_PATH),
            'abc123',
            $lineCoverage,
            [],
            [
                0 => ['name' => 'SmallTest::testOne', 'size' => 'small', 'status' => 'passed', 'time' => 0.0],
                1 => ['name' => 'MediumTest::testOne', 'size' => 'medium', 'status' => 'passed', 'time' => 0.0],
                2 => ['name' => 'LargeTest::testOne', 'size' => 'large', 'status' => 'passed', 'time' => 0.0],
            ],
            [],
            [],
            [],
            new LinesOfCode(35, 0, 35),
            false,
            false,
            null,
            SourceLines::fromAnalysisResult(
                new AnalysisResult(
                    [],
                    [],
                    [],
                    [],
                    new LinesOfCode(35, 0, 35),
                    $linesOfStatements,
                    [],
                    [],
                    [],
                ),
            ),
        );
    }

    /**
     * @param array<non-empty-string, ProcessedFunctionCoverageData> $functionCoverage
     */
    private function file(array $functionCoverage = []): FileNode
    {
        return new FileNode(
            'BankAccount.php',
            new DirectoryNode(TEST_FILES_PATH),
            'abc123',
            [13 => [0 => 1], 14 => [0 => 1], 16 => []],
            $functionCoverage,
            [0 => ['name' => 'BankAccountTest::testBalanceCanBeSet', 'size' => 'small', 'status' => 'passed', 'time' => 0.0]],
            [],
            [],
            [],
            new LinesOfCode(35, 0, 35),
            $functionCoverage !== [],
        );
    }
}
