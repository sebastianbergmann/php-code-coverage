<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage;

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use function array_fill;
use function array_keys;
use function escapeshellarg;
use function json_decode;
use function putenv;
use function serialize;
use function shell_exec;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;
use function unserialize;
use Closure;
use CoveredParentClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Ticket;
use ReflectionClass;
use ReflectionProperty;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\StaticAnalysis\BytecodeLines;
use SebastianBergmann\CodeCoverage\StaticAnalysis\CacheWarmer;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ExecutableLinesClassifier;
use SebastianBergmann\CodeCoverage\StaticAnalysis\Registry;
use SebastianBergmann\CodeCoverage\Test\Target\Target;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\Environment\Runtime;

#[CoversClass(CodeCoverage::class)]
#[Medium]
final class CodeCoverageTest extends TestCase
{
    private ?CodeCoverage $coverage = null;

    /**
     * @return non-empty-array<non-empty-string, array{0: TestSize}>
     */
    public static function sizesForWhichUnintentionallyCoveredCodeIsNotChecked(): array
    {
        return [
            'medium' => [TestSize::Medium],
            'large'  => [TestSize::Large],
        ];
    }

    /**
     * @return non-empty-array<non-empty-string, array{0: ?TestSize}>
     */
    public static function sizesForWhichUnintentionallyCoveredCodeIsChecked(): array
    {
        return [
            'no size' => [null],
            'unknown' => [TestSize::Unknown],
            'small'   => [TestSize::Small],
        ];
    }

    protected function setUp(): void
    {
        $runtime = new Runtime;

        if ($runtime->canCollectCodeCoverage()) {
            $filter = new Filter;

            $this->coverage = new CodeCoverage(
                (new Selector)->select($filter),
                $filter,
            );
        }
    }

    public function testCollect(): void
    {
        $this->requireDriver();

        $coverage = $this->getLineCoverageForBankAccount();

        $this->assertEquals(
            $this->getExpectedLineCoverageDataArrayForBankAccount(),
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );

        $this->assertEquals(
            [
                'BankAccountTest::testBalanceIsInitiallyZero'       => ['size' => 'unknown', 'status' => 'unknown', 'time' => 0.1],
                'BankAccountTest::testBalanceCannotBecomeNegative'  => ['size' => 'unknown', 'status' => 'unknown', 'time' => 0.2],
                'BankAccountTest::testBalanceCannotBecomeNegative2' => ['size' => 'unknown', 'status' => 'unknown', 'time' => 0.3],
                'BankAccountTest::testDepositWithdrawMoney'         => ['size' => 'unknown', 'status' => 'unknown', 'time' => 0.4],
            ],
            $coverage->getTests(),
        );
    }

    public function testIncludeListFiltering(): void
    {
        $coverage = $this->requireDriver();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [
                29 => -1,
                31 => -1,
            ],
            TEST_FILES_PATH . 'CoverageClassTest.php' => [
                29 => -1,
                31 => -1,
            ],
        ]);

        $coverage->append($data, 'A test', true);

        $this->assertContains(TEST_FILES_PATH . 'BankAccount.php', $coverage->getData()->coveredFiles());
        $this->assertNotContains(TEST_FILES_PATH . 'CoverageClassTest.php', $coverage->getData()->coveredFiles());
    }

    public function testExcludeNonExecutableLines(): void
    {
        $coverage = $this->requireDriver();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => array_fill(1, 100, -1),
        ]);

        $coverage->append($data, 'A test', true);

        $expectedLineCoverage = [
            TEST_FILES_PATH . 'BankAccount.php' => [
                8  => [],
                13 => [],
                14 => [],
                16 => [],
                22 => [],
                24 => [],
                29 => [],
                31 => [],
                32 => null,
            ],
        ];

        $this->assertEquals($expectedLineCoverage, $coverage->getData()->lineCoverage());
    }

    public function testMerge(): void
    {
        $this->requireDriver();

        $coverage = $this->getLineCoverageForBankAccountForFirstTwoTests();

        $coverage->merge($this->getLineCoverageForBankAccountForLastTwoTests());

        $this->assertEquals(
            $this->getExpectedLineCoverageDataArrayForBankAccount(),
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    public function testMergeReverseOrder(): void
    {
        $this->requireDriver();

        $coverage = $this->getLineCoverageForBankAccountForLastTwoTests();

        $coverage->merge($this->getLineCoverageForBankAccountForFirstTwoTests());

        $this->assertEquals(
            $this->getExpectedLineCoverageDataArrayForBankAccountInReverseOrder(),
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    public function testMergesTheTestsOfAnotherInstance(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $coverage->setTests(
            [
                'testOne' => ['size' => 'small', 'status' => 'success', 'time' => 0.1],
                'testTwo' => ['size' => 'small', 'status' => 'failure', 'time' => 0.2],
            ],
        );

        $other = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $other->setTests(
            [
                'testTwo'   => ['size' => 'medium', 'status' => 'success', 'time' => 0.3],
                'testThree' => ['size' => 'large', 'status' => 'success', 'time' => 0.4],
            ],
        );

        $coverage->merge($other);

        $this->assertSame(
            [
                'testOne'   => ['size' => 'small', 'status' => 'success', 'time' => 0.1],
                'testTwo'   => ['size' => 'medium', 'status' => 'success', 'time' => 0.3],
                'testThree' => ['size' => 'large', 'status' => 'success', 'time' => 0.4],
            ],
            $coverage->getTests(),
        );
    }

    public function testMerge2(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $coverage->merge($this->getLineCoverageForBankAccount());

        $this->assertEquals(
            $this->getExpectedLineCoverageDataArrayForBankAccount(),
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    public function testClearCache(): void
    {
        $coverage = $this->requireDriver();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => -1],
        ]);

        $coverage->append($data, 'A test', true);

        $report1 = $coverage->getReport();

        $coverage->clearCache();

        $report2 = $coverage->getReport();

        $this->assertNotSame($report1, $report2);
    }

    public function testSetData(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $data = new ProcessedCodeCoverageData;

        $coverage->setData($data);

        $this->assertSame($data, $coverage->getData(true));
    }

    public function testSetTests(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $tests = [
            'test1' => ['size' => 'small', 'status' => 'success', 'time' => 0.1],
        ];

        $coverage->setTests($tests);

        $this->assertSame($tests, $coverage->getTests());
    }

    public function testEnableAndDisableCheckForUnintentionallyCoveredCode(): void
    {
        $coverage = $this->requireDriver();

        $coverage->enableCheckForUnintentionallyCoveredCode();
        $coverage->disableCheckForUnintentionallyCoveredCode();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => 1, 31 => 1],
        ]);

        $coverage->append($data, 'A test', true);

        $this->assertNotSame([], $coverage->getTests());
    }

    public function testIncludeAndExcludeUncoveredFiles(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $coverage->excludeUncoveredFiles();
        $coverage->includeUncoveredFiles();

        $this->assertNotNull($coverage->getData(true));
    }

    public function testEnableAndDisableAnnotationsForIgnoringCode(): void
    {
        $coverage = $this->requireDriver();

        $coverage->disableAnnotationsForIgnoringCode();
        $coverage->enableAnnotationsForIgnoringCode();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => -1],
        ]);

        $coverage->append($data, 'A test', true);

        $this->assertNotSame([], $coverage->getData()->coveredFiles());
    }

    public function testIgnoreAndDoNotIgnoreDeprecatedCode(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $coverage->ignoreDeprecatedCode();
        $coverage->doNotIgnoreDeprecatedCode();

        $this->assertNotNull($coverage->getData(true));
    }

    public function testCacheStaticAnalysisAndDoNotCacheStaticAnalysis(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $this->assertFalse($coverage->cachesStaticAnalysis());

        $directory = sys_get_temp_dir();

        $this->assertNotSame('', $directory);

        $coverage->cacheStaticAnalysis($directory);

        $this->assertTrue($coverage->cachesStaticAnalysis());

        $coverage->doNotCacheStaticAnalysis();

        $this->assertFalse($coverage->cachesStaticAnalysis());
    }

    public function testCacheDirectoryReturnsCacheDirectory(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $dir = sys_get_temp_dir();

        $this->assertNotSame('', $dir);

        $coverage->cacheStaticAnalysis($dir);

        $this->assertSame($dir, $coverage->cacheDirectory());
    }

    #[RequiresPhp('>= 8.6.0-dev')]
    public function testDeterminesTheBytecodeOnlyOfTheFilesThatAreAnalysed(): void
    {
        $executed    = TEST_FILES_PATH . 'source_for_bytecode_analysis.php';
        $notExecuted = TEST_FILES_PATH . 'source_without_ignore.php';

        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                $executed => [18 => Driver::LINE_EXECUTED],
            ]),
        );

        $driver->markAsNotDependingOnCompilation();

        $filter = new Filter;
        $filter->includeFiles([$executed, $notExecuted]);

        $this->resetRegistry();

        try {
            $coverage = new CodeCoverage($driver, $filter);

            $coverage->start('test');
            $coverage->stop();

            $this->assertSame(
                [$executed],
                $this->filesWhoseBytecodeWasAnalysed(),
                'Only the bytecode of the files that were executed is analysed when the coverage data of a test is processed',
            );

            $coverage->getData();

            $this->assertSame(
                [$executed, $notExecuted],
                $this->filesWhoseBytecodeWasAnalysed(),
                'The bytecode of the files that were not executed is analysed when they are added to the coverage data',
            );
        } finally {
            $this->resetRegistry();
        }
    }

    public function testWarmCacheThrowsWhenStaticAnalysisCacheIsNotConfigured(): void
    {
        $coverage = new CodeCoverage(new FakeDriver, new Filter);

        $this->expectException(StaticAnalysisCacheNotConfiguredException::class);

        $coverage->warmCache();
    }

    public function testWarmsCacheForFilesInFilter(): void
    {
        $filter = new Filter;
        $filter->includeFile(TEST_FILES_PATH . 'source_without_ignore.php');

        $coverage = new CodeCoverage(new FakeDriver, $filter);
        $coverage->cacheStaticAnalysis(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-code-coverage-warm-cache-test-' . uniqid());

        $this->assertSame(['cacheHits' => 0, 'cacheMisses' => 1], $coverage->warmCache());
        $this->assertSame(['cacheHits' => 1, 'cacheMisses' => 0], $coverage->warmCache());
    }

    #[RequiresPhp('>= 8.6.0-dev')]
    public function testWarmsCacheForAnalysisOfBytecodeForDriverWhoseLinesDoNotDependOnCompilation(): void
    {
        $driver = new FakeDriver;
        $driver->markAsNotDependingOnCompilation();

        $this->assertWarmsCacheFor(ExecutableLinesClassifier::Bytecode, $driver);
    }

    public function testWarmsCacheForAnalysisOfSyntaxForDriverWhoseLinesDependOnCompilationWhenCodeIsNotCompiledLikeForBytecodeAnalysis(): void
    {
        if (ExecutableLinesClassifier::compilationMatchesBytecodeAnalysis()) {
            $this->markTestSkipped('This test requires that code is not compiled by OPcache without optimizations');
        }

        $this->assertWarmsCacheFor(ExecutableLinesClassifier::Syntax, new FakeDriver);
    }

    public function testCacheDirectoryThrowsWhenNotConfigured(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $this->expectException(StaticAnalysisCacheNotConfiguredException::class);

        $coverage->cacheDirectory();
    }

    /**
     * @deprecated Tests deprecated functionality
     */
    public function testDisableBranchAndPathCoverageAndCollectsBranchAndPathCoverage(): void
    {
        $driver = $this->createStub(Driver::class);
        $driver->method('granularity')->willReturn(Granularity::Line);

        $coverage = new CodeCoverage($driver, new Filter);

        $this->assertFalse($coverage->collectsBranchAndPathCoverage());

        $coverage->disableBranchAndPathCoverage();

        $this->assertFalse($coverage->collectsBranchAndPathCoverage());
    }

    /**
     * @deprecated Tests deprecated functionality
     */
    public function testEnableBranchAndPathCoverage(): void
    {
        $coverage = new CodeCoverage(new FakeDriver, new Filter);

        $this->assertFalse($coverage->collectsBranchAndPathCoverage());

        $coverage->enableBranchAndPathCoverage();

        $this->assertTrue($coverage->collectsBranchAndPathCoverage());
    }

    public function testAppendThrowsWhenIdIsNull(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $this->expectException(TestIdMissingException::class);

        $coverage->append(
            RawCodeCoverageData::fromLineCoverage([]),
        );
    }

    public function testAppendReturnsEarlyWhenAppendIsFalse(): void
    {
        $coverage = $this->requireDriver();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => 1],
        ]);

        $coverage->append($data, 'A test', false);

        $this->assertSame([], $coverage->getTests());
    }

    public function testEdgesTakenInRunWhoseCoverageIsDiscardedAreNotRecorded(): void
    {
        $file = TEST_FILES_PATH . 'BankAccount.php';

        $driver = new FakeDriver(
            $this->executionOfSetBalance(true),
            $this->executionOfSetBalance(false),
        );

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('Test whose coverage is discarded');
        $coverage->stop(false);

        $coverage->start('Test whose coverage is recorded');
        $coverage->stop();

        $functionCoverage = $coverage->getData()->functionCoverage();

        $this->assertArrayHasKey($file, $functionCoverage);
        $this->assertArrayHasKey('BankAccount->setBalance', $functionCoverage[$file]);

        $branches = $functionCoverage[$file]['BankAccount->setBalance']->branches;

        $this->assertArrayHasKey(0, $branches);
        $this->assertArrayHasKey(1, $branches);
        $this->assertArrayHasKey(2, $branches);

        // only the edge taken by the test whose coverage is recorded was taken
        $this->assertSame([0 => 0, 1 => 1], $branches[0]->out_hit);
        $this->assertSame([], $branches[1]->hit);
        $this->assertSame([0 => 1], $branches[2]->hit);
    }

    public function testAppendReturnsEarlyWhenLineCoverageIsEmpty(): void
    {
        $coverage = $this->requireDriver();

        $data = RawCodeCoverageData::fromLineCoverage([]);

        $coverage->append($data, 'A test', true);

        $this->assertSame([], $coverage->getTests());
    }

    public function testGetDataIncludesUncoveredFiles(): void
    {
        $coverage = $this->requireDriver();

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = $coverage->getData();

        $this->assertContains(TEST_FILES_PATH . 'BankAccount.php', $data->coveredFiles());
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1335')]
    public function testMergeDoesNotAddLinesFromDataForFileThatWasNotExecutedToDataForFileThatWasExecuted(): void
    {
        $file = TEST_FILES_PATH . 'source_with_property_hook_and_method.php';

        $executed = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $executed->filter()->includeFile($file);
        // PCOV 1.0.12 and earlier do not report the lines of property hooks
        $executed->append(RawCodeCoverageData::fromLineCoverage([$file => [14 => 1]]), 'test');

        $notExecuted = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $notExecuted->filter()->includeFile($file);

        $this->assertSame([$file => [8 => [], 14 => []]], $notExecuted->getData()->lineCoverage());

        $notExecuted->merge($executed);

        $this->assertSame(
            [$file => [14 => ['test' => 1]]],
            $this->lineCoverageKeyedByTestId($notExecuted->getData()),
        );
    }

    public function testGetDataExcludesUncoveredFilesWhenRaw(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = $coverage->getData(true);

        $this->assertSame([], $data->coveredFiles());
    }

    public function testAnalyserUsesCacheWhenConfigured(): void
    {
        $coverage = $this->requireDriver();

        $tmpDir = tempnam(sys_get_temp_dir(), 'phpcc_');
        unlink($tmpDir);

        $coverage->cacheStaticAnalysis($tmpDir);
        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => -1],
        ]);

        $coverage->append($data, 'A test', true);

        $this->assertTrue($coverage->cachesStaticAnalysis());
        $this->assertSame($tmpDir, $coverage->cacheDirectory());
    }

    public function testDisableAnnotationsForIgnoringCodeSkipsIgnoredLinesFilter(): void
    {
        $coverage = $this->requireDriver();

        $coverage->disableAnnotationsForIgnoringCode();
        $coverage->filter()->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $data = RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php' => [29 => -1],
        ]);

        $coverage->append($data, 'A test', true);

        $this->assertContains(TEST_FILES_PATH . 'BankAccount.php', $coverage->getData()->coveredFiles());
    }

    public function testEmptyTargetCollectionIsValidWithoutBuildingCodeUnitMap(): void
    {
        $coverage = new CodeCoverage(
            $this->createStub(Driver::class),
            new Filter,
        );

        $this->assertTrue($coverage->validate(TargetCollection::fromArray([]))->isSuccess());
    }

    public function testFileThatCannotBeParsedHasCoverageBasedOnRawDriverData(): void
    {
        $file = TEST_FILES_PATH . 'source_that_cannot_be_parsed.php';

        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                $file => [3 => 1, 5 => 1],
            ]),
        );

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('A test', null, true);
        $coverage->stop();

        $parseErrors = $coverage->parseErrors();

        $this->assertArrayHasKey($file, $parseErrors);
        $this->assertStringContainsString('Syntax error', $parseErrors[$file]);

        $lineCoverage = $this->lineCoverageKeyedByTestId($coverage->getData());

        $this->assertArrayHasKey($file, $lineCoverage);

        // Line 3 is removed by the line-based @codeCoverageIgnore annotations,
        // which do not require the parser; line 5 keeps the raw driver data
        $this->assertSame([5 => ['A test' => 1]], $lineCoverage[$file]);
    }

    #[RequiresPhp('>= 8.6.0-dev')]
    public function testDeterminesExecutableLinesFromBytecodeForDriverWhoseLinesDoNotDependOnCompilation(): void
    {
        $driver = $this->driverForSourceForBytecodeAnalysis();
        $driver->markAsNotDependingOnCompilation();

        $this->assertSame(
            [
                18 => ['A test' => 1],
                24 => ['A test' => 1],
                26 => ['A test' => 1],
                31 => ['A test' => 1],
                33 => ['A test' => 1],
                37 => [],
                41 => [],
            ],
            $this->lineCoverageOfSourceForBytecodeAnalysis($driver),
        );
    }

    public function testKeepsLinesThatWereNotExecutedOfDriverWhoseLinesDoNotDependOnCompilation(): void
    {
        $file = TEST_FILES_PATH . 'source_ternary_in_array_literal.php';

        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                $file => [
                    5 => Driver::LINE_EXECUTED,
                    6 => Driver::LINE_EXECUTED,
                    7 => Driver::LINE_NOT_EXECUTED,
                ],
            ]),
        );

        $driver->markAsNotDependingOnCompilation();

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('A test');
        $coverage->stop();

        $lineCoverage = $coverage->getData()->lineCoverage();

        $this->assertArrayHasKey($file, $lineCoverage);
        $this->assertArrayHasKey(6, $lineCoverage[$file]);
        $this->assertArrayHasKey(7, $lineCoverage[$file]);
        $this->assertNotSame([], $lineCoverage[$file][6]);
        $this->assertSame([], $lineCoverage[$file][7]);
    }

    public function testDeterminesExecutableLinesFromSyntaxForDriverWhoseLinesDependOnCompilationWhenCodeIsNotCompiledLikeForBytecodeAnalysis(): void
    {
        if (ExecutableLinesClassifier::compilationMatchesBytecodeAnalysis()) {
            $this->markTestSkipped('This test requires that code is not compiled by OPcache without optimizations');
        }

        $this->assertSame(
            [
                7  => ['A test' => 1],
                18 => ['A test' => 1],
                24 => ['A test' => 1],
                26 => ['A test' => 1],
                31 => ['A test' => 1],
                32 => ['A test' => 1],
                33 => ['A test' => 1],
                34 => ['A test' => 1],
                37 => [],
                41 => [],
            ],
            $this->lineCoverageOfSourceForBytecodeAnalysis($this->driverForSourceForBytecodeAnalysis()),
        );
    }

    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testLinesThatAreReportedForFileAfterTheFileWasFirstReportedAreNotDiscarded(): void
    {
        $file = TEST_FILES_PATH . 'source_with_two_methods.php';

        // Xdebug 3.6 reports the lines of ClassWithTwoMethods::two() only once a file
        // was compiled while code coverage data was collected when source_with_two_methods.php
        // was compiled before the collection of code coverage data was started
        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([$file => [8 => 1, 9 => -1]]),
            RawCodeCoverageData::fromLineCoverage([$file => [8 => 1, 9 => -1, 13 => -1, 14 => -1]]),
        );

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('first');
        $coverage->stop();

        $coverage->start('second');
        $coverage->stop();

        $this->assertSame(
            [$file => [8 => ['first' => 1, 'second' => 1], 13 => []]],
            $this->lineCoverageKeyedByTestId($coverage->getData(true)),
        );
    }

    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testDataForFileThatWasReportedBeforeIsIgnoredWhenNoLineOfTheFileWasExecuted(): void
    {
        $file = TEST_FILES_PATH . 'source_with_two_methods.php';

        // Xdebug 3.6 reports data for every file it analysed since the collection of code
        // coverage data was first started, even when no line of the file was executed
        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([$file => [8 => 1, 9 => -1]]),
            RawCodeCoverageData::fromLineCoverage([$file => [8 => -1, 9 => -1, 13 => -1, 14 => -1]]),
        );

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('first');
        $coverage->stop();

        $coverage->start('second');
        $coverage->stop();

        $this->assertSame(['first'], array_keys($coverage->getTests()));

        $this->assertSame(
            [$file => [8 => ['first' => 1], 13 => []]],
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testGetDataIncludesFunctionsAndMethodsTheDriverDidNotReport(): void
    {
        $file = TEST_FILES_PATH . 'source_with_two_methods.php';

        $this->assertSame(
            [$file => [8 => ['test' => 1], 13 => []]],
            $this->lineCoverageKeyedByTestId($this->coverageForClassWithTwoMethodsOfWhichOnlyOneIsReported()->getData()),
        );
    }

    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testGetDataIncludesAllLinesOfFunctionsAndMethodsTheDriverDidNotReport(): void
    {
        $file = TEST_FILES_PATH . 'source_with_method_with_function_call_that_is_not_reported.php';

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage(
            new FakeDriver(RawCodeCoverageData::fromLineCoverage([$file => [8 => 1, 9 => -1]])),
            $filter,
        );

        $coverage->start('test');
        $coverage->stop();

        $this->assertSame(
            [$file => [8 => ['test' => 1], 13 => [], 15 => []]],
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testGetDataIncludesFunctionsAndMethodsTheDriverDidNotReportWhenUncoveredFilesAreExcluded(): void
    {
        $file     = TEST_FILES_PATH . 'source_with_two_methods.php';
        $coverage = $this->coverageForClassWithTwoMethodsOfWhichOnlyOneIsReported();

        $coverage->excludeUncoveredFiles();

        $this->assertSame(
            [$file => [8 => ['test' => 1], 13 => []]],
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    public function testGetDataExcludesFunctionsAndMethodsTheDriverDidNotReportWhenRaw(): void
    {
        $file = TEST_FILES_PATH . 'source_with_two_methods.php';

        $this->assertSame(
            [$file => [8 => ['test' => 1]]],
            $this->lineCoverageKeyedByTestId($this->coverageForClassWithTwoMethodsOfWhichOnlyOneIsReported()->getData(true)),
        );
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1430')]
    public function testMethodThatReturnsNowdocIsCoveredWhenDriverReportsLineThatFollowsOpeningLineOfNowdoc(): void
    {
        if (ExecutableLinesClassifier::compilationMatchesBytecodeAnalysis()) {
            $this->markTestSkipped('This test requires that code is not compiled by OPcache without optimizations');
        }

        $file = TEST_FILES_PATH . 'source_with_method_that_returns_nowdoc.php';

        $filter = new Filter;
        $filter->includeFile($file);

        // PHP attributes the return statement to the line that follows the
        // opening line of the nowdoc
        $coverage = new CodeCoverage(
            new FakeDriver(RawCodeCoverageData::fromLineCoverage([$file => [9 => 1, 16 => 1]])),
            $filter,
        );

        $coverage->start('test');
        $coverage->stop();

        $this->assertSame(
            [
                $file => [
                    9  => ['test' => 1],
                    16 => ['test' => 1],
                    8  => ['test' => 1],
                    11 => ['test' => 1],
                ],
            ],
            $this->lineCoverageKeyedByTestId($coverage->getData()),
        );
    }

    public function testMethodThatReturnsNowdocIsCoveredWhenDriverReportsEmptyLineThatFollowsOpeningLineOfNowdoc(): void
    {
        if (ExecutableLinesClassifier::compilationMatchesBytecodeAnalysis()) {
            $this->markTestSkipped('This test requires that code is not compiled by OPcache without optimizations');
        }

        $this->assertSame(
            [
                9  => ['test' => 1],
                16 => ['test' => 1],
                8  => ['test' => 1],
                11 => ['test' => 1],
            ],
            $this->lineCoverageOfMethodThatReturnsNowdocThatStartsWithEmptyLine(false),
        );
    }

    #[RequiresPhp('>= 8.6.0-dev')]
    public function testMethodThatReturnsNowdocIsCoveredWhenDriverReportsEmptyLineThatFollowsOpeningLineOfNowdocAndExecutableLinesAreDeterminedFromBytecode(): void
    {
        $this->assertSame(
            [
                9  => ['test' => 1],
                16 => ['test' => 1],
            ],
            $this->lineCoverageOfMethodThatReturnsNowdocThatStartsWithEmptyLine(true),
        );
    }

    #[RequiresPhpExtension('xdebug', '>= 3.1.0')]
    #[Ticket('https://bugs.xdebug.org/view.php?id=2438')]
    public function testLinesOfMethodThatWasNotExecutedAreReportedForClassThatWasCompiledBeforeCollectionOfCodeCoverageDataWasStarted(): void
    {
        putenv('XDEBUG_MODE=coverage');

        $output = shell_exec(
            sprintf(
                '%s -d xdebug.mode=coverage %s',
                escapeshellarg(PHP_BINARY),
                escapeshellarg(TEST_FILES_PATH . 'collect_coverage_for_class_compiled_before_collection_was_started.php'),
            ),
        );

        $this->assertIsString($output);

        $this->assertSame(
            [8 => [0 => 1], 13 => []],
            json_decode($output, true),
            $output,
        );
    }

    public function testDataNotFilteredUsingTargetsIsNotCollectedByDefault(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass();

        $this->assertFalse($coverage->hasDataNotFilteredUsingTargets());

        $this->expectException(DataNotFilteredUsingTargetsNotCollectedException::class);

        $coverage->dataNotFilteredUsingTargets();
    }

    public function testDataNotFilteredUsingTargetsIsNotNarrowedToTargetsOfTest(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(true);

        $this->assertSame(
            [TEST_FILES_PATH . 'BankAccount.php'],
            $this->filesExecutedByTest($coverage, 'A test'),
        );

        $this->assertSame(
            [
                TEST_FILES_PATH . 'BankAccount.php',
                TEST_FILES_PATH . 'CoveredClass.php',
            ],
            array_keys($coverage->dataNotFilteredUsingTargets()->lineCoverage()),
        );
    }

    public function testDataNotFilteredUsingTargetsIsCollectedForTestThatCoversNothing(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(true, false);

        $this->assertSame([], $this->filesExecutedByTest($coverage, 'A test'));

        $this->assertSame(
            [
                TEST_FILES_PATH . 'BankAccount.php',
                TEST_FILES_PATH . 'CoveredClass.php',
            ],
            array_keys($coverage->dataNotFilteredUsingTargets()->lineCoverage()),
        );
    }

    public function testDataNotFilteredUsingTargetsIsDiscardedWhenTheNextTestStarts(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(true);

        $this->assertTrue($coverage->hasDataNotFilteredUsingTargets());

        $coverage->start('Another test');

        $this->assertFalse($coverage->hasDataNotFilteredUsingTargets());
    }

    public function testDataNotFilteredUsingTargetsIsDiscardedWhenCollectedDataIsCleared(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(true);

        $this->assertTrue($coverage->hasDataNotFilteredUsingTargets());

        $coverage->clear();

        $this->assertFalse($coverage->hasDataNotFilteredUsingTargets());
    }

    public function testCollectionOfDataNotFilteredUsingTargetsCanBeDisabled(): void
    {
        $coverage = $this->coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(true);

        $this->assertTrue($coverage->hasDataNotFilteredUsingTargets());

        $coverage->disableCollectionOfDataNotFilteredUsingTargets();

        $this->assertFalse($coverage->hasDataNotFilteredUsingTargets());
    }

    #[DataProvider('sizesForWhichUnintentionallyCoveredCodeIsNotChecked')]
    public function testAppendDoesNotCheckForUnintentionallyCoveredCodeWhenSizePassedIsMediumOrLarge(TestSize $size): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $coverage->append($this->dataForTestThatExecutesBankAccountAndCoveredClass(), 'A test', true, null, $this->coversBankAccount(), null, 0.0, $size);

        $this->assertSame(
            ['A test' => ['size' => $size->asString(), 'status' => 'unknown', 'time' => 0.0]],
            $coverage->getTests(),
        );
    }

    #[DataProvider('sizesForWhichUnintentionallyCoveredCodeIsChecked')]
    public function testAppendChecksForUnintentionallyCoveredCodeWhenSizeIsNeitherMediumNorLarge(?TestSize $size): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $this->expectException(UnintentionallyCoveredCodeException::class);

        $coverage->append($this->dataForTestThatExecutesBankAccountAndCoveredClass(), 'A test', true, null, $this->coversBankAccount(), null, 0.0, $size);
    }

    public function testCodeThatIsUsedByTestIsNotUnintentionallyCoveredCode(): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $coverage->append(
            $this->dataForTestThatExecutesBankAccountAndCoveredClass(),
            'A test',
            true,
            null,
            $this->coversBankAccount(),
            TargetCollection::fromArray([Target::forFile(TEST_FILES_PATH . 'CoveredClass.php')]),
        );

        $this->assertSame([TEST_FILES_PATH . 'BankAccount.php'], $this->filesExecutedByTest($coverage, 'A test'));
    }

    public function testCodeInSubclassOfExcludedClassIsNotUnintentionallyCoveredCode(): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $coverage->excludeSubclassesOfThisClassFromUnintentionallyCoveredCodeCheck(CoveredParentClass::class);

        $coverage->append($this->dataForTestThatExecutesBankAccountAndCoveredClass(), 'A test', true, null, $this->coversBankAccount());

        $this->assertSame([TEST_FILES_PATH . 'BankAccount.php'], $this->filesExecutedByTest($coverage, 'A test'));
    }

    public function testSizePassedToAppendTakesPrecedenceOverSizePassedToStart(): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $coverage->start('A test', TestSize::Small);
        $coverage->append($this->dataForTestThatExecutesBankAccountAndCoveredClass(), 'A test', true, null, $this->coversBankAccount(), null, 0.0, TestSize::Medium);

        $this->assertSame(
            ['A test' => ['size' => 'medium', 'status' => 'unknown', 'time' => 0.0]],
            $coverage->getTests(),
        );
    }

    public function testSmallSizePassedToAppendTakesPrecedenceOverMediumSizePassedToStart(): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode();

        $coverage->start('A test', TestSize::Medium);

        $this->expectException(UnintentionallyCoveredCodeException::class);

        $coverage->append($this->dataForTestThatExecutesBankAccountAndCoveredClass(), 'A test', true, null, $this->coversBankAccount(), null, 0.0, TestSize::Small);
    }

    public function testStopUsesSizePassedToStart(): void
    {
        $coverage = $this->coverageThatChecksForUnintentionallyCoveredCode(
            $this->dataForTestThatExecutesBankAccountAndCoveredClass(),
        );

        $coverage->start('A test', TestSize::Medium);
        $coverage->stop(true, null, $this->coversBankAccount());

        $this->assertSame(
            ['A test' => ['size' => 'medium', 'status' => 'unknown', 'time' => 0.0]],
            $coverage->getTests(),
        );
    }

    public function testCanBeSerializedWhenDriverCannotBeSerialized(): void
    {
        $filter = new Filter;
        $filter->includeFile(TEST_FILES_PATH . 'BankAccount.php');

        $coverage = new CodeCoverage($this->driverThatCannotBeSerialized(), $filter);
        $coverage->start('test', TestSize::Small);
        $coverage->stop();

        $unserialized = $this->serializeAndUnserialize($coverage);

        $this->assertSame($coverage->getTests(), $unserialized->getTests());
        $this->assertSame($coverage->filter()->files(), $unserialized->filter()->files());
        $this->assertSame($coverage->driverInformation(), $unserialized->driverInformation());
        $this->assertNotSame([], $unserialized->getData(true)->lineCoverage());
        $this->assertEquals($coverage->getData(), $unserialized->getData());
        $this->assertSame($coverage->getReport()->numberOfExecutedLines(), $unserialized->getReport()->numberOfExecutedLines());
    }

    public function testCanBeMergedAfterItWasUnserialized(): void
    {
        $collected = new CodeCoverage($this->driverThatCannotBeSerialized(), new Filter);
        $collected->start('test', TestSize::Small);
        $collected->stop();

        $coverage = new CodeCoverage($this->driverThatCannotBeSerialized(), new Filter);
        $coverage->merge($this->serializeAndUnserialize($collected));

        $this->assertSame($collected->getTests(), $coverage->getTests());
        $this->assertEquals($collected->getData(true)->lineCoverage(), $coverage->getData(true)->lineCoverage());
    }

    public function testCannotCollectCodeCoverageAfterItWasUnserialized(): void
    {
        $coverage = $this->serializeAndUnserialize(new CodeCoverage($this->driverThatCannotBeSerialized(), new Filter));

        $this->expectException(CodeCoverageCannotBeCollectedException::class);

        $coverage->start('test');
    }

    public function testDataNotFilteredUsingFilterIsNotCollectedByDefault(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter(false);

        $this->assertFalse($coverage->hasDataNotFilteredUsingFilter());

        $this->expectException(DataNotFilteredUsingFilterNotCollectedException::class);

        $coverage->dataNotFilteredUsingFilter();
    }

    public function testDataNotFilteredUsingFilterHasFilesThatAreNotInFilter(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter();

        $this->assertSame(
            [TEST_FILES_PATH . 'BankAccount.php'],
            $this->filesExecutedByTest($coverage, 'A test'),
        );

        $this->assertSame(
            [
                TEST_FILES_PATH . 'BankAccount.php'  => [8 => 1],
                TEST_FILES_PATH . 'CoveredClass.php' => [27 => 1],
            ],
            $coverage->dataNotFilteredUsingFilter()->lineCoverage(),
        );
    }

    public function testDataNotFilteredUsingFilterIsCollectedForTestThatCoversNothing(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter(true, false);

        $this->assertSame([], $this->filesExecutedByTest($coverage, 'A test'));

        $this->assertSame(
            [
                TEST_FILES_PATH . 'BankAccount.php',
                TEST_FILES_PATH . 'CoveredClass.php',
            ],
            array_keys($coverage->dataNotFilteredUsingFilter()->lineCoverage()),
        );
    }

    public function testDataNotFilteredUsingFilterIsDiscardedWhenTheNextTestStarts(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter();

        $this->assertTrue($coverage->hasDataNotFilteredUsingFilter());

        $coverage->start('Another test');

        $this->assertFalse($coverage->hasDataNotFilteredUsingFilter());
    }

    public function testDataNotFilteredUsingFilterIsDiscardedWhenCollectedDataIsCleared(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter();

        $this->assertTrue($coverage->hasDataNotFilteredUsingFilter());

        $coverage->clear();

        $this->assertFalse($coverage->hasDataNotFilteredUsingFilter());
    }

    public function testCollectionOfDataNotFilteredUsingFilterCanBeDisabled(): void
    {
        $coverage = $this->coverageForTestThatAlsoExecutesCodeThatIsNotInFilter();

        $this->assertTrue($coverage->hasDataNotFilteredUsingFilter());

        $coverage->disableCollectionOfDataNotFilteredUsingFilter();

        $this->assertFalse($coverage->hasDataNotFilteredUsingFilter());
    }

    /**
     * The driver reports the lines of ClassWithTwoMethods::one(), which the test executed, but
     * not the lines of ClassWithTwoMethods::two(), like Xdebug 3.6 does when the class was
     * compiled before the collection of code coverage data was started.
     */
    private function coverageForClassWithTwoMethodsOfWhichOnlyOneIsReported(): CodeCoverage
    {
        $file = TEST_FILES_PATH . 'source_with_two_methods.php';

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage(
            new FakeDriver(RawCodeCoverageData::fromLineCoverage([$file => [8 => 1, 9 => -1]])),
            $filter,
        );

        $coverage->start('test');
        $coverage->stop();

        return $coverage;
    }

    /**
     * @return list<string>
     */
    private function filesExecutedByTest(CodeCoverage $coverage, string $testId): array
    {
        $files = [];

        foreach ($this->lineCoverageKeyedByTestId($coverage->getData(true)) as $file => $lines) {
            foreach ($lines as $tests) {
                if (isset($tests[$testId])) {
                    $files[] = $file;

                    break;
                }
            }
        }

        return $files;
    }

    /**
     * The test declares that it covers BankAccount, but also executes code in
     * CoveredClass.
     */
    private function coverageForTestThatCoversBankAccountButAlsoExecutesCoveredClass(bool $collectDataNotFilteredUsingTargets = false, bool $coversBankAccount = true): CodeCoverage
    {
        $bankAccount  = TEST_FILES_PATH . 'BankAccount.php';
        $coveredClass = TEST_FILES_PATH . 'CoveredClass.php';

        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                $bankAccount  => [8 => 1],
                $coveredClass => [27 => 1],
            ]),
        );

        $filter = new Filter;
        $filter->includeFiles([$bankAccount, $coveredClass]);

        $coverage = new CodeCoverage($driver, $filter);
        $coverage->excludeUncoveredFiles();

        if ($collectDataNotFilteredUsingTargets) {
            $coverage->enableCollectionOfDataNotFilteredUsingTargets();
        }

        $covers = false;

        if ($coversBankAccount) {
            $covers = TargetCollection::fromArray([Target::forFile($bankAccount)]);
        }

        $coverage->start('A test');
        $coverage->stop(true, null, $covers);

        return $coverage;
    }

    /**
     * @return list<string> the files whose bytecode was analysed by the analysers that Registry creates
     */
    private function filesWhoseBytecodeWasAnalysed(): array
    {
        $bytecodeLines = (new ReflectionClass(Registry::class))->getStaticPropertyValue('bytecodeLines');

        $this->assertInstanceOf(BytecodeLines::class, $bytecodeLines);

        $lines = (new ReflectionProperty(BytecodeLines::class, 'lines'))->getValue($bytecodeLines);

        $this->assertIsArray($lines);

        return array_keys($lines);
    }

    private function resetRegistry(): void
    {
        $registry = new ReflectionClass(Registry::class);

        $registry->setStaticPropertyValue('analysers', []);
        $registry->setStaticPropertyValue('cachingSourceAnalysers', []);
        $registry->setStaticPropertyValue('bytecodeLines', null);
    }

    /**
     * Asserts that the cache for the static analysis that is warmed for the
     * given driver is the cache for the analysis with the given classifier.
     */
    private function assertWarmsCacheFor(ExecutableLinesClassifier $classifier, FakeDriver $driver): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-code-coverage-warm-cache-test-' . uniqid();

        $filter = new Filter;
        $filter->includeFile(TEST_FILES_PATH . 'source_for_bytecode_analysis.php');

        $coverage = new CodeCoverage($driver, $filter);
        $coverage->cacheStaticAnalysis($directory);

        $this->assertSame(['cacheHits' => 0, 'cacheMisses' => 1], $coverage->warmCache());

        $this->assertSame(
            ['cacheHits' => 1, 'cacheMisses' => 0],
            (new CacheWarmer)->warmCache($directory, true, false, $filter, $classifier),
        );
    }

    /**
     * The driver reports every line of source_for_bytecode_analysis.php that
     * the analysis of its syntax or of its bytecode counts as executable.
     */
    private function driverForSourceForBytecodeAnalysis(): FakeDriver
    {
        return new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                TEST_FILES_PATH . 'source_for_bytecode_analysis.php' => [
                    7  => Driver::LINE_EXECUTED,
                    18 => Driver::LINE_EXECUTED,
                    24 => Driver::LINE_EXECUTED,
                    26 => Driver::LINE_EXECUTED,
                    31 => Driver::LINE_EXECUTED,
                    32 => Driver::LINE_EXECUTED,
                    33 => Driver::LINE_EXECUTED,
                    34 => Driver::LINE_EXECUTED,
                    37 => Driver::LINE_NOT_EXECUTED,
                    41 => Driver::LINE_NOT_EXECUTED,
                ],
            ]),
        );
    }

    /**
     * @return array<int, ?array<string, int>>
     */
    private function lineCoverageOfSourceForBytecodeAnalysis(FakeDriver $driver): array
    {
        $file = TEST_FILES_PATH . 'source_for_bytecode_analysis.php';

        $filter = new Filter;
        $filter->includeFile($file);

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('A test');
        $coverage->stop();

        return $this->lineCoverageKeyedByTestId($coverage->getData())[$file] ?? [];
    }

    /**
     * PHP attributes the return statement to the line that follows the opening line
     * of the nowdoc, which is empty.
     *
     * @return array<int, ?array<string, int>>
     */
    private function lineCoverageOfMethodThatReturnsNowdocThatStartsWithEmptyLine(bool $determineExecutableLinesFromBytecode): array
    {
        $file = TEST_FILES_PATH . 'source_with_method_that_returns_nowdoc_that_starts_with_empty_line.php';

        $filter = new Filter;
        $filter->includeFile($file);

        $driver = new FakeDriver(RawCodeCoverageData::fromLineCoverage([$file => [9 => 1, 16 => 1]]));

        if ($determineExecutableLinesFromBytecode) {
            $driver->markAsNotDependingOnCompilation();
        }

        $coverage = new CodeCoverage($driver, $filter);

        $coverage->start('test');
        $coverage->stop();

        return $this->lineCoverageKeyedByTestId($coverage->getData())[$file] ?? [];
    }

    /**
     * BankAccount::setBalance() either sets the balance (edge 0 out of the decision
     * on line 13) or throws an exception (edge 1).
     */
    private function executionOfSetBalance(bool $balanceIsSet): RawCodeCoverageData
    {
        $set    = $balanceIsSet ? 1 : 0;
        $thrown = $balanceIsSet ? 0 : 1;

        return RawCodeCoverageData::fromXdebugWithPathCoverage(
            [
                TEST_FILES_PATH . 'BankAccount.php' => [
                    'lines' => [
                        13 => 1,
                        14 => $balanceIsSet ? 1 : -1,
                        16 => $balanceIsSet ? -1 : 1,
                        18 => $balanceIsSet ? 1 : -1,
                    ],
                    'functions' => [
                        'BankAccount->setBalance' => [
                            'branches' => [
                                0 => ['op_start' => 0, 'op_end' => 4, 'line_start' => 11, 'line_end' => 13, 'hit' => 1, 'out' => [0 => 1, 1 => 2], 'out_hit' => [0 => $set, 1 => $thrown]],
                                1 => ['op_start' => 5, 'op_end' => 8, 'line_start' => 14, 'line_end' => 18, 'hit' => $set, 'out' => [], 'out_hit' => []],
                                2 => ['op_start' => 9, 'op_end' => 13, 'line_start' => 16, 'line_end' => 16, 'hit' => $thrown, 'out' => [], 'out_hit' => []],
                            ],
                            'paths' => [
                                0 => ['path' => [0 => 0, 1 => 1], 'hit' => $set],
                                1 => ['path' => [0 => 0, 1 => 2], 'hit' => $thrown],
                            ],
                        ],
                    ],
                ],
            ],
        );
    }

    /**
     * The driver returns the given data, one element per call to stop().
     */
    private function coverageThatChecksForUnintentionallyCoveredCode(RawCodeCoverageData ...$coveragePerStop): CodeCoverage
    {
        $filter = new Filter;

        $filter->includeFiles(
            [
                TEST_FILES_PATH . 'BankAccount.php',
                TEST_FILES_PATH . 'CoveredClass.php',
            ],
        );

        $coverage = new CodeCoverage(new FakeDriver(...$coveragePerStop), $filter);

        $coverage->enableCheckForUnintentionallyCoveredCode();

        return $coverage;
    }

    private function driverThatCannotBeSerialized(): Driver
    {
        return new class extends Driver
        {
            private readonly Closure $collector;

            public function __construct()
            {
                $this->collector = static fn (): array => [TEST_FILES_PATH . 'BankAccount.php' => [8 => 1]];

                $this->setGranularity(Granularity::LineAndBranch);
            }

            public function name(): string
            {
                return 'Driver';
            }

            public function version(): string
            {
                return '1.0.0';
            }

            public function start(): void
            {
            }

            public function stop(): RawCodeCoverageData
            {
                return RawCodeCoverageData::fromLineCoverage(($this->collector)());
            }

            public function linesDependOnCompilation(): bool
            {
                return false;
            }

            protected function canCollectBranchCoverage(): bool
            {
                return true;
            }
        };
    }

    private function serializeAndUnserialize(CodeCoverage $coverage): CodeCoverage
    {
        $unserialized = unserialize(serialize($coverage));

        $this->assertInstanceOf(CodeCoverage::class, $unserialized);

        return $unserialized;
    }

    /**
     * The test executes code in BankAccount, which it covers according to
     * coversBankAccount(), and in CoveredClass, which it does not cover.
     */
    private function dataForTestThatExecutesBankAccountAndCoveredClass(): RawCodeCoverageData
    {
        return RawCodeCoverageData::fromLineCoverage([
            TEST_FILES_PATH . 'BankAccount.php'  => [8 => 1],
            TEST_FILES_PATH . 'CoveredClass.php' => [27 => 1],
        ]);
    }

    private function coversBankAccount(): TargetCollection
    {
        return TargetCollection::fromArray([Target::forFile(TEST_FILES_PATH . 'BankAccount.php')]);
    }

    /**
     * The test executes code in BankAccount, which is in the filter, and in
     * CoveredClass, which is not.
     */
    private function coverageForTestThatAlsoExecutesCodeThatIsNotInFilter(bool $collectDataNotFilteredUsingFilter = true, bool $coversSomething = true): CodeCoverage
    {
        $bankAccount = TEST_FILES_PATH . 'BankAccount.php';

        $driver = new FakeDriver(
            RawCodeCoverageData::fromLineCoverage([
                $bankAccount                         => [8 => 1],
                TEST_FILES_PATH . 'CoveredClass.php' => [27 => 1],
            ]),
        );

        $filter = new Filter;
        $filter->includeFile($bankAccount);

        $coverage = new CodeCoverage($driver, $filter);
        $coverage->excludeUncoveredFiles();

        if ($collectDataNotFilteredUsingFilter) {
            $coverage->enableCollectionOfDataNotFilteredUsingFilter();
        }

        $coverage->start('A test');
        $coverage->stop(true, null, $coversSomething ? null : false);

        return $coverage;
    }

    private function requireDriver(): CodeCoverage
    {
        if ($this->coverage === null) {
            $this->markTestSkipped('No code coverage driver available');
        }

        return $this->coverage;
    }
}
