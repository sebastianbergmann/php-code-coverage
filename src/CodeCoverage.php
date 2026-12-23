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

use function array_diff;
use function array_keys;
use function array_values;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\UnserializedDriver;
use SebastianBergmann\CodeCoverage\Node\Builder;
use SebastianBergmann\CodeCoverage\Node\Directory;
use SebastianBergmann\CodeCoverage\StaticAnalysis\CacheWarmer;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ExecutableLinesClassifier;
use SebastianBergmann\CodeCoverage\StaticAnalysis\FileAnalyser;
use SebastianBergmann\CodeCoverage\StaticAnalysis\Registry;
use SebastianBergmann\CodeCoverage\Test\Target\MapBuilder;
use SebastianBergmann\CodeCoverage\Test\Target\Mapper;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollection;
use SebastianBergmann\CodeCoverage\Test\Target\TargetCollectionValidator;
use SebastianBergmann\CodeCoverage\Test\Target\ValidationResult;
use SebastianBergmann\CodeCoverage\Test\TestSize;
use SebastianBergmann\CodeCoverage\Test\TestStatus;

/**
 * Provides collection functionality for PHP code coverage information.
 *
 * @phpstan-type TestType array{size: string, status: string, time: float}
 * @phpstan-type TargetedLines array<non-empty-string, list<positive-int>>
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final class CodeCoverage
{
    private const string UNCOVERED_FILES = 'UNCOVERED_FILES';
    private readonly Driver $driver;
    private readonly Filter $filter;
    private ?Mapper $targetMapper = null;

    /**
     * @var ?non-empty-string
     */
    private ?string $cacheDirectory                  = null;
    private bool $checkForUnintentionallyCoveredCode = false;
    private bool $includeUncoveredFiles              = true;
    private bool $ignoreDeprecatedCode               = false;
    private bool $useAnnotationsForIgnoringCode      = true;
    private bool $collectDataNotFilteredUsingTargets = false;

    /**
     * The code coverage data for the test that was processed most recently, as
     * it was before it was filtered using the code coverage targets that test
     * declares.
     */
    private ?RawCodeCoverageData $dataNotFilteredUsingTargets = null;
    private bool $collectDataNotFilteredUsingFilter           = false;

    /**
     * The code coverage data for the test that was processed most recently, as
     * it was before it was filtered using the code coverage filter.
     */
    private ?RawCodeCoverageData $dataNotFilteredUsingFilter = null;

    /**
     * @var list<class-string>
     */
    private array $parentClassesExcludedFromUnintentionallyCoveredCodeCheck = [];

    /**
     * @var ?non-empty-string
     */
    private ?string $currentId     = null;
    private ?TestSize $currentSize = null;
    private ProcessedCodeCoverageData $data;

    /**
     * @var array<non-empty-string, TestType>
     */
    private array $tests             = [];
    private ?Directory $cachedReport = null;

    /**
     * How the executable lines are determined; selected for the driver when it
     * is first needed.
     */
    private ?ExecutableLinesClassifier $executableLinesClassifier = null;

    public function __construct(Driver $driver, Filter $filter)
    {
        $this->driver = $driver;
        $this->filter = $filter;
        $this->data   = new ProcessedCodeCoverageData($driver->collectsHitCounts());
    }

    /**
     * The driver is replaced with what is known about it: a driver may hold
     * what cannot be serialized, and an object that was unserialized is not used
     * to collect code coverage but to merge or to report what was collected.
     *
     * The report and the map of the code coverage targets are left out because
     * they are built again when they are needed.
     *
     * @return array{driver: UnserializedDriver, filter: Filter, cacheDirectory: ?non-empty-string, checkForUnintentionallyCoveredCode: bool, includeUncoveredFiles: bool, ignoreDeprecatedCode: bool, useAnnotationsForIgnoringCode: bool, collectDataNotFilteredUsingTargets: bool, dataNotFilteredUsingTargets: ?RawCodeCoverageData, collectDataNotFilteredUsingFilter: bool, dataNotFilteredUsingFilter: ?RawCodeCoverageData, parentClassesExcludedFromUnintentionallyCoveredCodeCheck: list<class-string>, currentId: ?non-empty-string, currentSize: ?TestSize, data: ProcessedCodeCoverageData, tests: array<non-empty-string, TestType>, executableLinesClassifier: ?ExecutableLinesClassifier}
     */
    public function __serialize(): array
    {
        return [
            'driver'                                                   => UnserializedDriver::from($this->driver),
            'filter'                                                   => $this->filter,
            'cacheDirectory'                                           => $this->cacheDirectory,
            'checkForUnintentionallyCoveredCode'                       => $this->checkForUnintentionallyCoveredCode,
            'includeUncoveredFiles'                                    => $this->includeUncoveredFiles,
            'ignoreDeprecatedCode'                                     => $this->ignoreDeprecatedCode,
            'useAnnotationsForIgnoringCode'                            => $this->useAnnotationsForIgnoringCode,
            'collectDataNotFilteredUsingTargets'                       => $this->collectDataNotFilteredUsingTargets,
            'dataNotFilteredUsingTargets'                              => $this->dataNotFilteredUsingTargets,
            'collectDataNotFilteredUsingFilter'                        => $this->collectDataNotFilteredUsingFilter,
            'dataNotFilteredUsingFilter'                               => $this->dataNotFilteredUsingFilter,
            'parentClassesExcludedFromUnintentionallyCoveredCodeCheck' => $this->parentClassesExcludedFromUnintentionallyCoveredCodeCheck,
            'currentId'                                                => $this->currentId,
            'currentSize'                                              => $this->currentSize,
            'data'                                                     => $this->data,
            'tests'                                                    => $this->tests,
            'executableLinesClassifier'                                => $this->executableLinesClassifier,
        ];
    }

    /**
     * @param array{driver: UnserializedDriver, filter: Filter, cacheDirectory: ?non-empty-string, checkForUnintentionallyCoveredCode: bool, includeUncoveredFiles: bool, ignoreDeprecatedCode: bool, useAnnotationsForIgnoringCode: bool, collectDataNotFilteredUsingTargets: bool, dataNotFilteredUsingTargets: ?RawCodeCoverageData, collectDataNotFilteredUsingFilter: bool, dataNotFilteredUsingFilter: ?RawCodeCoverageData, parentClassesExcludedFromUnintentionallyCoveredCodeCheck: list<class-string>, currentId: ?non-empty-string, currentSize: ?TestSize, data: ProcessedCodeCoverageData, tests: array<non-empty-string, TestType>, executableLinesClassifier: ?ExecutableLinesClassifier} $data
     */
    public function __unserialize(array $data): void
    {
        $this->driver                                                   = $data['driver'];
        $this->filter                                                   = $data['filter'];
        $this->cacheDirectory                                           = $data['cacheDirectory'];
        $this->checkForUnintentionallyCoveredCode                       = $data['checkForUnintentionallyCoveredCode'];
        $this->includeUncoveredFiles                                    = $data['includeUncoveredFiles'];
        $this->ignoreDeprecatedCode                                     = $data['ignoreDeprecatedCode'];
        $this->useAnnotationsForIgnoringCode                            = $data['useAnnotationsForIgnoringCode'];
        $this->collectDataNotFilteredUsingTargets                       = $data['collectDataNotFilteredUsingTargets'];
        $this->dataNotFilteredUsingTargets                              = $data['dataNotFilteredUsingTargets'];
        $this->collectDataNotFilteredUsingFilter                        = $data['collectDataNotFilteredUsingFilter'];
        $this->dataNotFilteredUsingFilter                               = $data['dataNotFilteredUsingFilter'];
        $this->parentClassesExcludedFromUnintentionallyCoveredCodeCheck = $data['parentClassesExcludedFromUnintentionallyCoveredCodeCheck'];
        $this->currentId                                                = $data['currentId'];
        $this->currentSize                                              = $data['currentSize'];
        $this->data                                                     = $data['data'];
        $this->tests                                                    = $data['tests'];
        $this->executableLinesClassifier                                = $data['executableLinesClassifier'];
    }

    /**
     * @internal This method is not covered by the backward compatibility promise for phpunit/php-code-coverage
     */
    public function getReport(): Directory
    {
        if ($this->cachedReport === null) {
            $this->cachedReport = new Builder($this->analyser())->build($this->getData(), $this->tests);
        }

        return $this->cachedReport;
    }

    /**
     * Clears collected code coverage data.
     */
    public function clear(): void
    {
        $this->currentId                   = null;
        $this->currentSize                 = null;
        $this->data                        = new ProcessedCodeCoverageData($this->driver->collectsHitCounts());
        $this->tests                       = [];
        $this->cachedReport                = null;
        $this->dataNotFilteredUsingTargets = null;
        $this->dataNotFilteredUsingFilter  = null;
    }

    /**
     * @internal
     */
    public function clearCache(): void
    {
        $this->cachedReport = null;
    }

    /**
     * Returns the filter object used.
     */
    public function filter(): Filter
    {
        return $this->filter;
    }

    /**
     * Returns the collected code coverage data.
     */
    public function getData(bool $raw = false): ProcessedCodeCoverageData
    {
        if (!$raw) {
            $this->addUnreportedCodeUnits();

            if ($this->includeUncoveredFiles) {
                $this->addUncoveredFilesFromFilter();
            }
        }

        return $this->data;
    }

    /**
     * Sets the coverage data.
     */
    public function setData(ProcessedCodeCoverageData $data): void
    {
        $this->data = $data;
    }

    /**
     * @return array<non-empty-string, TestType>
     */
    public function getTests(): array
    {
        return $this->tests;
    }

    /**
     * @param array<non-empty-string, TestType> $tests
     */
    public function setTests(array $tests): void
    {
        $this->tests = $tests;
    }

    /**
     * Returns the files that could not be parsed for static analysis,
     * mapped to the parser's error message.
     *
     * Code coverage for these files is based on the raw data reported by the
     * driver: no refinement of executable lines, no dead code detection, and
     * no information about code units.
     *
     * @return array<non-empty-string, non-empty-string>
     */
    public function parseErrors(): array
    {
        return $this->analyser()->parseErrors();
    }

    /**
     * @param non-empty-string $id
     */
    public function start(string $id, ?TestSize $size = null, bool $clear = false): void
    {
        if ($clear) {
            $this->clear();
        }

        $this->currentId   = $id;
        $this->currentSize = $size;

        $this->driver->start();

        $this->cachedReport                = null;
        $this->dataNotFilteredUsingTargets = null;
        $this->dataNotFilteredUsingFilter  = null;
    }

    public function stop(bool $append = true, ?TestStatus $status = null, null|false|TargetCollection $covers = null, ?TargetCollection $uses = null, float $time = 0.0): RawCodeCoverageData
    {
        $data = $this->driver->stop();

        $this->append($data, null, $append, $status, $covers, $uses, $time);

        $this->currentId    = null;
        $this->currentSize  = null;
        $this->cachedReport = null;

        return $data;
    }

    /**
     * @param ?non-empty-string $id
     *
     * @throws ReflectionException
     * @throws TestIdMissingException
     * @throws UnintentionallyCoveredCodeException
     */
    public function append(RawCodeCoverageData $rawData, ?string $id = null, bool $append = true, ?TestStatus $status = null, null|false|TargetCollection $covers = null, ?TargetCollection $uses = null, float $time = 0.0, ?TestSize $size = null): void
    {
        if ($id === null) {
            $id = $this->currentId;
        }

        if ($id === null) {
            throw new TestIdMissingException;
        }

        if ($status === null) {
            $status = TestStatus::Unknown;
        }

        if ($covers === null) {
            $covers = TargetCollection::fromArray([]);
        }

        if ($uses === null) {
            $uses = TargetCollection::fromArray([]);
        }

        if ($size === null) {
            $size = $this->currentSize;
        }

        if ($size === null) {
            $size = TestSize::Unknown;
        }

        $this->cachedReport = null;

        /*
         * The data is kept before anything is removed from it: a consumer that
         * asks what code a test depends on also needs the code that is not
         * subject to code coverage analysis.
         */
        if ($this->collectDataNotFilteredUsingFilter) {
            $this->dataNotFilteredUsingFilter = clone $rawData;
        }

        $filterProcessor = new FilterProcessor;

        $filterProcessor->removeDataForKnownFilesThatWereNotExecuted($rawData, $this->data);
        $filterProcessor->applyFilter($rawData, $this->filter);

        $analyser = $this->analyser($this->filesIn($rawData));

        $filterProcessor->applyExecutableLinesFilter(
            $rawData,
            $this->filter,
            $analyser,
            $this->driver->linesDependOnCompilation(),
        );

        if ($this->useAnnotationsForIgnoringCode) {
            $filterProcessor->applyIgnoredLinesFilter($rawData, $this->filter, $analyser);
        }

        /*
         * The data is kept before it is filtered using the code coverage
         * targets of the test, and before it is discarded for a test that
         * declares that it covers nothing: what a test executed is not what it
         * declares it covers, and a consumer that asks what code a test
         * depends on needs the former.
         */
        if ($this->collectDataNotFilteredUsingTargets) {
            $this->dataNotFilteredUsingTargets = clone $rawData;
        }

        if ($id === self::UNCOVERED_FILES) {
            $this->data->initializeUncoveredFiles($rawData);

            return;
        }

        $this->data->initializeUnseenData($rawData);

        if (!$append) {
            return;
        }

        $linesToBeCovered = false;

        if ($covers !== false) {
            $linesToBeCovered = [];

            if ($covers->isNotEmpty()) {
                $linesToBeCovered = $this->targetMapper()->mapTargets($covers);
            }
        } else {
            $covers = TargetCollection::fromArray([]);
        }

        $linesToBeUsed = [];

        if ($linesToBeCovered !== false && $linesToBeCovered !== [] && $uses->isNotEmpty()) {
            $linesToBeUsed = $this->targetMapper()->mapTargets($uses);
        }

        if ($linesToBeCovered === false) {
            $rawData->clear();
        } elseif ($linesToBeCovered !== []) {
            $filterProcessor->applyCoversAndUsesFilter(
                $rawData,
                $linesToBeCovered,
                $linesToBeUsed,
                $size,
                $this->checkForUnintentionallyCoveredCode,
                $this->targetMapper(),
                $this->parentClassesExcludedFromUnintentionallyCoveredCodeCheck,
                $covers,
                $uses,
            );
        }

        if ($rawData->lineCoverage() === []) {
            return;
        }

        $this->tests[$id] = [
            'size'   => $size->asString(),
            'status' => $status->asString(),
            'time'   => $time,
        ];

        $this->data->markCodeAsExecutedByTestCase($id, $rawData);
    }

    public function merge(self $that): void
    {
        $this->filter->includeFiles(
            $that->filter()->files(),
        );

        $this->data->merge($that->data);

        // The tests are added to the ones merged so far rather than merged
        // with them into a new array: that would copy every test merged so
        // far on each merge, which made merging the code coverage of many
        // processes, one after another, quadratic.
        foreach ($that->getTests() as $id => $test) {
            $this->tests[$id] = $test;
        }

        $this->cachedReport = null;
    }

    public function enableCheckForUnintentionallyCoveredCode(): void
    {
        $this->checkForUnintentionallyCoveredCode = true;
    }

    public function disableCheckForUnintentionallyCoveredCode(): void
    {
        $this->checkForUnintentionallyCoveredCode = false;
    }

    public function includeUncoveredFiles(): void
    {
        $this->includeUncoveredFiles = true;
    }

    public function excludeUncoveredFiles(): void
    {
        $this->includeUncoveredFiles = false;
    }

    public function enableAnnotationsForIgnoringCode(): void
    {
        $this->useAnnotationsForIgnoringCode = true;
    }

    public function disableAnnotationsForIgnoringCode(): void
    {
        $this->useAnnotationsForIgnoringCode = false;
    }

    public function ignoreDeprecatedCode(): void
    {
        $this->ignoreDeprecatedCode = true;
    }

    public function doNotIgnoreDeprecatedCode(): void
    {
        $this->ignoreDeprecatedCode = false;
    }

    /**
     * Keeps the code coverage data for each test as it was before it was
     * filtered using the code coverage targets that test declares.
     *
     * The data is kept for one test at a time, and is only meaningful until the
     * next test is processed.
     */
    public function enableCollectionOfDataNotFilteredUsingTargets(): void
    {
        $this->collectDataNotFilteredUsingTargets = true;
    }

    public function disableCollectionOfDataNotFilteredUsingTargets(): void
    {
        $this->collectDataNotFilteredUsingTargets = false;
        $this->dataNotFilteredUsingTargets        = null;
    }

    /**
     * @phpstan-assert-if-true !null $this->dataNotFilteredUsingTargets
     */
    public function hasDataNotFilteredUsingTargets(): bool
    {
        return $this->dataNotFilteredUsingTargets !== null;
    }

    /**
     * Returns the code coverage data for the test that was processed most
     * recently, as it was before it was filtered using the code coverage
     * targets that test declares.
     *
     * The data is still filtered using the code coverage filter: code that is
     * not part of the code that is subject to code coverage analysis is not
     * reported by the driver in the first place.
     *
     * @throws DataNotFilteredUsingTargetsNotCollectedException
     */
    public function dataNotFilteredUsingTargets(): RawCodeCoverageData
    {
        if (!$this->hasDataNotFilteredUsingTargets()) {
            throw new DataNotFilteredUsingTargetsNotCollectedException(
                'Code coverage data that is not filtered using code coverage targets was not collected',
            );
        }

        return $this->dataNotFilteredUsingTargets;
    }

    /**
     * Keeps the code coverage data for each test as it was before it was
     * filtered using the code coverage filter.
     *
     * The data is kept for one test at a time, and is only meaningful until the
     * next test is processed.
     */
    public function enableCollectionOfDataNotFilteredUsingFilter(): void
    {
        $this->collectDataNotFilteredUsingFilter = true;
    }

    public function disableCollectionOfDataNotFilteredUsingFilter(): void
    {
        $this->collectDataNotFilteredUsingFilter = false;
        $this->dataNotFilteredUsingFilter        = null;
    }

    /**
     * @phpstan-assert-if-true !null $this->dataNotFilteredUsingFilter
     */
    public function hasDataNotFilteredUsingFilter(): bool
    {
        return $this->dataNotFilteredUsingFilter !== null;
    }

    /**
     * Returns the code coverage data for the test that was processed most
     * recently, as it was before it was filtered using the code coverage
     * filter.
     *
     * The data is what the driver reported: a driver that is configured to only
     * collect data for the files in the code coverage filter does not report
     * other files.
     *
     * @throws DataNotFilteredUsingFilterNotCollectedException
     */
    public function dataNotFilteredUsingFilter(): RawCodeCoverageData
    {
        if (!$this->hasDataNotFilteredUsingFilter()) {
            throw new DataNotFilteredUsingFilterNotCollectedException(
                'Code coverage data that is not filtered using the code coverage filter was not collected',
            );
        }

        return $this->dataNotFilteredUsingFilter;
    }

    /**
     * @phpstan-assert-if-true !null $this->cacheDirectory
     */
    public function cachesStaticAnalysis(): bool
    {
        return $this->cacheDirectory !== null;
    }

    /**
     * @param non-empty-string $directory
     */
    public function cacheStaticAnalysis(string $directory): void
    {
        $this->cacheDirectory = $directory;
    }

    public function doNotCacheStaticAnalysis(): void
    {
        $this->cacheDirectory = null;
    }

    /**
     * Warms the cache for the static analysis of the files in the filter: the
     * files are analysed the way they are analysed when the code coverage data
     * of this object is processed, with the configuration of this object and
     * with the executable lines determined from the syntax or from the
     * bytecode of the files, whichever is used for its driver (see
     * ExecutableLinesClassifier).
     *
     * @internal This method is not covered by the backward compatibility promise for phpunit/php-code-coverage
     *
     * @throws StaticAnalysisCacheNotConfiguredException
     *
     * @return array{cacheHits: non-negative-int, cacheMisses: non-negative-int}
     */
    public function warmCache(): array
    {
        return (new CacheWarmer)->warmCache(
            $this->cacheDirectory(),
            $this->useAnnotationsForIgnoringCode,
            $this->ignoreDeprecatedCode,
            $this->filter,
            $this->executableLinesClassifier(),
        );
    }

    /**
     * @throws StaticAnalysisCacheNotConfiguredException
     *
     * @return non-empty-string
     */
    public function cacheDirectory(): string
    {
        if (!$this->cachesStaticAnalysis()) {
            throw new StaticAnalysisCacheNotConfiguredException(
                'The static analysis cache is not configured',
            );
        }

        return $this->cacheDirectory;
    }

    /**
     * @param class-string $className
     */
    public function excludeSubclassesOfThisClassFromUnintentionallyCoveredCodeCheck(string $className): void
    {
        $this->parentClassesExcludedFromUnintentionallyCoveredCodeCheck[] = $className;
    }

    /**
     * @throws BranchCoverageNotSupportedException
     * @throws PathCoverageNotSupportedException
     *
     * @deprecated
     */
    public function enableBranchAndPathCoverage(): void
    {
        $this->driver->setGranularity(Granularity::LineBranchAndPath);
    }

    /**
     * @deprecated
     */
    public function disableBranchAndPathCoverage(): void
    {
        $this->driver->setGranularity(Granularity::Line);
    }

    /**
     * @deprecated
     */
    public function collectsBranchAndPathCoverage(): bool
    {
        return $this->driver->granularity() === Granularity::LineBranchAndPath;
    }

    public function validate(TargetCollection $targets): ValidationResult
    {
        if ($targets->isEmpty()) {
            return ValidationResult::success();
        }

        return (new TargetCollectionValidator)->validate($this->targetMapper(), $targets);
    }

    /**
     * @return array{name: non-empty-string, version: non-empty-string, granularity: 'Line'|'LineAndBranch'|'LineBranchAndPath'}
     *
     * @internal This method is not covered by the backward compatibility promise for phpunit/php-code-coverage
     */
    public function driverInformation(): array
    {
        return [
            'name'        => $this->driver->name(),
            'version'     => $this->driver->version(),
            'granularity' => $this->driver->granularity()->name,
        ];
    }

    /**
     * @throws UnintentionallyCoveredCodeException
     */
    private function addUncoveredFilesFromFilter(): void
    {
        $uncoveredFilesData = (new FilterProcessor)->uncoveredFilesFromFilter(
            $this->filter,
            $this->data,
            $this->analyser(
                array_values(array_diff($this->filter->files(), $this->data->coveredFiles())),
            ),
        );

        foreach ($uncoveredFilesData as $rawData) {
            $this->append($rawData, self::UNCOVERED_FILES);
        }
    }

    private function addUnreportedCodeUnits(): void
    {
        $unreportedCodeUnits = (new FilterProcessor)->unreportedCodeUnits(
            $this->filter,
            $this->data,
            $this->analyser(),
            $this->useAnnotationsForIgnoringCode,
        );

        foreach ($unreportedCodeUnits as $file => $codeUnits) {
            foreach ($codeUnits as $lines) {
                $this->data->initializeUnreportedCodeUnit($file, $lines);
            }
        }
    }

    private function targetMapper(): Mapper
    {
        if ($this->targetMapper !== null) {
            return $this->targetMapper;
        }

        $this->targetMapper = new Mapper(
            (new MapBuilder)->build($this->filter, $this->analyser($this->filter->files())),
        );

        return $this->targetMapper;
    }

    /**
     * @param list<non-empty-string> $filesToAnalyse the files that are about to be analysed, so that the bytecode of those whose analysis is not cached yet is analysed together (see Registry::analyser())
     */
    private function analyser(array $filesToAnalyse = []): FileAnalyser
    {
        return Registry::analyser(
            $this->cacheDirectory,
            $this->useAnnotationsForIgnoringCode,
            $this->ignoreDeprecatedCode,
            $this->executableLinesClassifier(),
            $filesToAnalyse,
        );
    }

    /**
     * @return list<non-empty-string> the files in the given code coverage data that are analysed
     */
    private function filesIn(RawCodeCoverageData $data): array
    {
        $files = [];

        foreach (array_keys($data->lineCoverage()) as $file) {
            if ($this->filter->isFile($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    private function executableLinesClassifier(): ExecutableLinesClassifier
    {
        if ($this->executableLinesClassifier === null) {
            $this->executableLinesClassifier = ExecutableLinesClassifier::select(
                $this->driver->linesDependOnCompilation(),
            );
        }

        return $this->executableLinesClassifier;
    }
}
