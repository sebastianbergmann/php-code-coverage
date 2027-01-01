<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Node;

use const DIRECTORY_SEPARATOR;
use function array_pop;
use function explode;
use function is_array;
use function is_file;
use function sha1_file;
use function str_ends_with;
use function substr;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\StaticAnalysis\FileAnalyser;
use SebastianBergmann\CodeCoverage\StaticAnalysis\SourceLines;
use SebastianBergmann\CodeCoverage\Test\TestSizes;
use SebastianBergmann\CodeCoverage\Util\PathReducer;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @phpstan-import-type TestType from CodeCoverage
 * @phpstan-import-type TestIndexType from ProcessedCodeCoverageData
 * @phpstan-import-type TestSizeSet from TestSizes
 *
 * @phpstan-type TestDataType array{name: non-empty-string, size: string, status: string, time: float}
 */
final readonly class Builder
{
    private FileAnalyser $analyser;

    public function __construct(FileAnalyser $analyser)
    {
        $this->analyser = $analyser;
    }

    /**
     * @param array<non-empty-string, TestType> $testResults
     */
    public function build(ProcessedCodeCoverageData $codeCoverage, array $testResults, string $basePath = ''): Directory
    {
        // Clone because path munging is destructive to the original data
        $codeCoverage = clone $codeCoverage;

        $commonPath = (new PathReducer)->reduce($codeCoverage);

        if ($commonPath === '') {
            $commonPath = '.';
        }

        $rootPath = $commonPath;

        if ($basePath !== '') {
            if ($commonPath === '.') {
                $rootPath = $basePath;
            } else {
                $rootPath = $this->path($basePath, $commonPath);
            }
        }

        $root = new Directory($rootPath, null);

        $testData = $this->testDataByTestIndex($codeCoverage->testIds(), $testResults);

        $this->addItems(
            $root,
            $this->buildDirectoryStructure($codeCoverage),
            $testData,
            // The test data is the same for every file of the report, so the
            // size of each test is resolved to its bit here instead of once
            // per file
            File::sizeBitByTestIndex($testData),
            $codeCoverage->collectsHitCounts(),
        );

        return $root;
    }

    /**
     * The path of the root directory already ends with the directory separator.
     *
     * @return non-empty-string
     */
    private function path(string $directory, string $name): string
    {
        if (!str_ends_with($directory, DIRECTORY_SEPARATOR)) {
            $directory .= DIRECTORY_SEPARATOR;
        }

        return $directory . $name;
    }

    /**
     * Combines the test index to test id table of the coverage data with the test results into
     * a map of test index to test data, so that consumers of the report tree can resolve the
     * test indexes used in the coverage data without a separate lookup table.
     *
     * @param array<TestIndexType, non-empty-string> $testIds
     * @param array<non-empty-string, TestType>      $testResults
     *
     * @return array<TestIndexType, TestDataType>
     */
    private function testDataByTestIndex(array $testIds, array $testResults): array
    {
        $testData = [];

        foreach ($testIds as $index => $id) {
            // Coverage data and test results are provided through separate setters
            // and can disagree; a test that covered code must remain attributable
            // in reports even when its metadata is missing
            $result = $testResults[$id] ?? ['size' => 'unknown', 'status' => 'unknown', 'time' => 0.0];

            $testData[$index] = [
                'name'   => $id,
                'size'   => $result['size'],
                'status' => $result['status'],
                'time'   => $result['time'],
            ];
        }

        return $testData;
    }

    /**
     * @param array<array-key, mixed>            $items
     * @param array<TestIndexType, TestDataType> $tests
     * @param array<TestIndexType, TestSizeSet>  $sizeBitByTestIndex
     */
    private function addItems(Directory $root, array $items, array $tests, array $sizeBitByTestIndex, bool $collectsHitCounts): void
    {
        foreach ($items as $key => $value) {
            $key = (string) $key;

            if ($value instanceof FileCoverageData) {
                $key      = substr($key, 0, -2);
                $filename = $this->path($root->pathAsString(), $key);

                $sha1 = false;

                if (is_file($filename)) {
                    $sha1 = sha1_file($filename);
                }

                if ($sha1 !== false) {
                    $analysisResult = $this->analyser->analyse($filename);

                    $root->addFile(
                        new File(
                            $key,
                            $root,
                            $sha1,
                            $value->lineCoverage,
                            $value->functionCoverage,
                            $tests,
                            $analysisResult->classes(),
                            $analysisResult->traits(),
                            $analysisResult->functions(),
                            $analysisResult->linesOfCode(),
                            $value->functionCoverage !== [],
                            $collectsHitCounts,
                            $sizeBitByTestIndex,
                            SourceLines::fromAnalysisResult($analysisResult),
                            $analysisResult->ignoredLines(),
                        ),
                    );
                } else {
                    $root->addFileThatWasNotFound($filename);
                }
            } elseif (is_array($value)) {
                $child = $root->addDirectory($key);

                $this->addItems($child, $value, $tests, $sizeBitByTestIndex, $collectsHitCounts);
            }
        }
    }

    /**
     * Builds an array representation of the directory structure.
     *
     * For instance,
     *
     * <code>
     * Array
     * (
     *     [Money.php] => Array
     *         (
     *             ...
     *         )
     *
     *     [MoneyBag.php] => Array
     *         (
     *             ...
     *         )
     * )
     * </code>
     *
     * is transformed into
     *
     * <code>
     * Array
     * (
     *     [.] => Array
     *         (
     *             [Money.php] => Array
     *                 (
     *                     ...
     *                 )
     *
     *             [MoneyBag.php] => Array
     *                 (
     *                     ...
     *                 )
     *         )
     * )
     * </code>
     *
     * @return array<array-key, mixed>
     */
    private function buildDirectoryStructure(ProcessedCodeCoverageData $codeCoverage): array
    {
        $result = [];

        $lineCoverage     = $codeCoverage->lineCoverage();
        $functionCoverage = $codeCoverage->functionCoverage();

        foreach ($codeCoverage->coveredFiles() as $originalPath) {
            $segments = explode(DIRECTORY_SEPARATOR, $originalPath);
            $file     = array_pop($segments);

            $cursor = &$result;

            foreach ($segments as $segment) {
                if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                    $cursor[$segment] = [];
                }

                $cursor = &$cursor[$segment];
            }

            $cursor[$file . '/f'] = new FileCoverageData(
                $lineCoverage[$originalPath] ?? [],
                $functionCoverage[$originalPath] ?? [],
            );

            unset($cursor);
        }

        return $result;
    }
}
