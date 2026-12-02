<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Report;

use DateTimeImmutable;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\Builder;
use SebastianBergmann\CodeCoverage\Node\Directory;
use SebastianBergmann\CodeCoverage\Report\Html\Colors;
use SebastianBergmann\CodeCoverage\Report\Html\CustomCssFile;
use SebastianBergmann\CodeCoverage\Report\Html\Facade as HtmlFacade;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use SebastianBergmann\CodeCoverage\Report\Jsonl\Facade as JsonlFacade;
use SebastianBergmann\CodeCoverage\Report\Xml\Facade as XmlFacade;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\StaticAnalysis\FileAnalyser;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingSourceAnalyser;
use SebastianBergmann\CodeCoverage\Util\Filesystem;
use SebastianBergmann\Environment\Runtime;

/**
 * @phpstan-import-type SerializedCoverage from Serializer
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final readonly class Facade
{
    private Directory $report;

    /**
     * @var array<non-empty-string, array{size: string, status: string, time: float}>
     */
    private array $testResults;

    public static function fromObject(CodeCoverage $codeCoverage): self
    {
        return new self(
            $codeCoverage->getReport(),
            $codeCoverage->getTests(),
        );
    }

    /**
     * @param SerializedCoverage $serializedCoverage
     */
    public static function fromSerializedData(array $serializedCoverage): self
    {
        return new self(
            self::buildReport($serializedCoverage),
            $serializedCoverage['testResults'],
        );
    }

    /**
     * @param array<non-empty-string, array{size: string, status: string, time: float}> $testResults
     */
    private function __construct(Directory $report, array $testResults)
    {
        $this->report      = $report;
        $this->testResults = $testResults;
    }

    /**
     * @param non-empty-string $target
     */
    public function renderHtml(string $target, string $generator = '', ?Colors $colors = null, ?Thresholds $thresholds = null, ?CustomCssFile $customCssFile = null, Views $views = Views::FileViewAndClassView): void
    {
        new HtmlFacade($generator, $colors, $thresholds, $customCssFile, $views)->process(
            $this->report,
            $target,
        );
    }

    /**
     * @param non-empty-string $target
     */
    public function renderXml(string $target, bool $includeSource = true, ?Runtime $runtime = null, ?DateTimeImmutable $buildDate = null, ?string $phpUnitVersion = null, ?string $coverageVersion = null, ?string $driverExtensionName = null, ?string $driverExtensionVersion = null): void
    {
        new XmlFacade($includeSource)->process(
            $target,
            $this->report,
            $this->testResults,
            $runtime,
            $buildDate,
            $phpUnitVersion,
            $coverageVersion,
            $driverExtensionName,
            $driverExtensionVersion,
        );
    }

    /**
     * @param non-empty-string $target
     * @param bool             $gapsOnly Whether only what is not covered is reported
     */
    public function renderJsonl(string $target, bool $gapsOnly = false): void
    {
        new JsonlFacade($gapsOnly)->process(
            $this->report,
            $target,
        );
    }

    /**
     * @param non-empty-string      $target
     * @param null|non-empty-string $name
     */
    public function renderClover(string $target, ?string $name = null): void
    {
        (new Clover)->process(
            $this->report,
            $target,
            $name,
        );
    }

    /**
     * @param non-empty-string      $target
     * @param null|non-empty-string $name
     */
    public function renderOpenClover(string $target, ?string $name = null): void
    {
        (new OpenClover)->process(
            $this->report,
            $target,
            $name,
        );
    }

    /**
     * @param non-empty-string $target
     */
    public function renderCobertura(string $target): void
    {
        (new Cobertura)->process(
            $this->report,
            $target,
        );
    }

    /**
     * @param non-empty-string      $target
     * @param null|non-empty-string $name
     */
    public function renderCrap4j(string $target, int $threshold = 30, ?string $name = null): void
    {
        new Crap4j($threshold)->process(
            $this->report,
            $target,
            $name,
        );
    }

    /**
     * The files for which there is code coverage data, but which are not part
     * of the report because they could not be found.
     *
     * Code coverage data that was collected in one location and is reported on
     * in another location, for instance, refers to files that cannot be found
     * when the path to the source code is not the one the data was collected for.
     *
     * @return list<non-empty-string>
     */
    public function filesThatWereNotFound(): array
    {
        return $this->report->filesThatWereNotFound();
    }

    public function summary(): Summary
    {
        return new Summary(
            $this->report->numberOfExecutableLines(),
            $this->report->numberOfExecutedLines(),
            $this->report->numberOfExecutableBranches(),
            $this->report->numberOfExecutedBranches(),
            $this->report->numberOfExecutablePaths(),
            $this->report->numberOfExecutedPaths(),
            $this->report->numberOfFilesWithoutBranchCoverageData(),
        );
    }

    /**
     * @param ?non-empty-string $target
     */
    public function renderText(?string $target, ?Thresholds $thresholds = null, bool $showUncoveredFiles = false, bool $showOnlySummary = false, bool $showColors = false): string
    {
        if ($thresholds === null) {
            $thresholds = Thresholds::default();
        }

        $buffer = new Text($thresholds, $showUncoveredFiles, $showOnlySummary)->process(
            $this->report,
            $showColors,
        );

        if ($target !== null) {
            Filesystem::write($target, $buffer);
        }

        return $buffer;
    }

    /**
     * Whether annotations were used for ignoring code when the code coverage
     * data was collected is not known here. They are used: a line that was
     * ignored then is known to be ignored, so that it does not inherit code
     * coverage data from the statement it belongs to (see
     * Node\File::lineCoverageDataInheritedFromStatements()). Nothing else
     * that the report is built from depends on this.
     *
     * @param SerializedCoverage $serializedCoverage
     */
    private static function buildReport(array $serializedCoverage): Directory
    {
        return new Builder(new FileAnalyser(new ParsingSourceAnalyser, true, false))->build(
            $serializedCoverage['codeCoverage'],
            $serializedCoverage['testResults'],
            $serializedCoverage['basePath'],
        );
    }
}
