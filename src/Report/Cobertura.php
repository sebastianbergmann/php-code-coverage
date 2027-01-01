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

use const DIRECTORY_SEPARATOR;
use function array_sum;
use function basename;
use function preg_match;
use function range;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function substr;
use function time;
use DOMDocument;
use SebastianBergmann\CodeCoverage\Node\Directory;
use SebastianBergmann\CodeCoverage\Node\File;
use SebastianBergmann\CodeCoverage\Util\EnsuresUtf8;
use SebastianBergmann\CodeCoverage\Util\Filesystem;
use SebastianBergmann\CodeCoverage\Util\Xml;
use SebastianBergmann\CodeCoverage\WriteOperationFailedException;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final class Cobertura
{
    use EnsuresUtf8;

    /**
     * @param null|non-empty-string $target
     *
     * @throws WriteOperationFailedException
     *
     * @return non-empty-string
     */
    public function process(Directory $report, ?string $target = null): string
    {
        $time = (string) time();

        $document = new DOMDocument('1.0', 'UTF-8');

        $coverageElement = $document->createElement('coverage');

        $linesValid   = $report->numberOfExecutableLines();
        $linesCovered = $report->numberOfExecutedLines();
        $lineRate     = $this->rate($linesCovered, $linesValid);
        $coverageElement->setAttribute('line-rate', (string) $lineRate);

        $branchesValid   = $report->numberOfExecutableBranches();
        $branchesCovered = $report->numberOfExecutedBranches();
        $branchRate      = $this->rate($branchesCovered, $branchesValid);
        $coverageElement->setAttribute('branch-rate', (string) $branchRate);

        $coverageElement->setAttribute('lines-covered', (string) $report->numberOfExecutedLines());
        $coverageElement->setAttribute('lines-valid', (string) $report->numberOfExecutableLines());
        $coverageElement->setAttribute('branches-covered', (string) $report->numberOfExecutedBranches());
        $coverageElement->setAttribute('branches-valid', (string) $report->numberOfExecutableBranches());
        $coverageElement->setAttribute('complexity', '');
        $coverageElement->setAttribute('version', '0.4');
        $coverageElement->setAttribute('timestamp', $time);

        $document->appendChild($coverageElement);

        $sourcesElement = $document->createElement('sources');
        $coverageElement->appendChild($sourcesElement);

        $sourceElement = $document->createElement('source', $this->ensureUtf8($report->pathAsString()));
        $sourcesElement->appendChild($sourceElement);

        $packagesElement = $document->createElement('packages');
        $coverageElement->appendChild($packagesElement);

        $complexity = 0;

        foreach ($report as $item) {
            if (!$item instanceof File) {
                continue;
            }

            $packageElement    = $document->createElement('package');
            $packageComplexity = 0;

            $packageElement->setAttribute('name', $this->ensureUtf8($this->relativePath($item, $report)));

            $linesValid   = $item->numberOfExecutableLines();
            $linesCovered = $item->numberOfExecutedLines();
            $lineRate     = $this->rate($linesCovered, $linesValid);

            $packageElement->setAttribute('line-rate', (string) $lineRate);

            $branchesValid   = $item->numberOfExecutableBranches();
            $branchesCovered = $item->numberOfExecutedBranches();
            $branchRate      = $this->rate($branchesCovered, $branchesValid);

            $packageElement->setAttribute('branch-rate', (string) $branchRate);

            $packageElement->setAttribute('complexity', '');
            $packagesElement->appendChild($packageElement);

            $classesElement = $document->createElement('classes');

            $packageElement->appendChild($classesElement);

            $classes      = $item->classesAndTraits();
            $coverageData = $item->lineCoverageData();

            foreach ($classes as $className => $class) {
                $complexity        += $class->ccn;
                $packageComplexity += $class->ccn;

                $linesValid   = $class->executableLines;
                $linesCovered = $class->executedLines;
                $lineRate     = $this->rate($linesCovered, $linesValid);

                $branchesValid   = $class->executableBranches;
                $branchesCovered = $class->executedBranches;
                $branchRate      = $this->rate($branchesCovered, $branchesValid);

                $classElement = $document->createElement('class');

                $classElement->setAttribute('name', $this->ensureUtf8($className));
                $classElement->setAttribute('filename', $this->ensureUtf8($this->relativePath($item, $report)));
                $classElement->setAttribute('line-rate', (string) $lineRate);
                $classElement->setAttribute('branch-rate', (string) $branchRate);
                $classElement->setAttribute('complexity', (string) $class->ccn);

                $classesElement->appendChild($classElement);

                $methodsElement = $document->createElement('methods');

                $classElement->appendChild($methodsElement);

                $classLinesElement = $document->createElement('lines');

                $classElement->appendChild($classLinesElement);

                foreach ($class->methods as $methodName => $method) {
                    if ($method->executableLines === 0) {
                        continue;
                    }

                    preg_match("/\((.*?)\)/", $method->signature, $signature);

                    $signatureArguments = $signature[1] ?? '';

                    $linesValid   = $method->executableLines;
                    $linesCovered = $method->executedLines;
                    $lineRate     = $linesCovered / $linesValid;

                    $branchesValid   = $method->executableBranches;
                    $branchesCovered = $method->executedBranches;
                    $branchRate      = $this->rate($branchesCovered, $branchesValid);

                    $methodElement = $document->createElement('method');

                    $methodElement->setAttribute('name', $this->ensureUtf8($methodName));
                    $methodElement->setAttribute('signature', $this->ensureUtf8($signatureArguments));
                    $methodElement->setAttribute('line-rate', (string) $lineRate);
                    $methodElement->setAttribute('branch-rate', (string) $branchRate);
                    $methodElement->setAttribute('complexity', (string) $method->ccn);

                    $methodLinesElement = $document->createElement('lines');

                    $methodElement->appendChild($methodLinesElement);

                    foreach (range($method->startLine, $method->endLine) as $line) {
                        if (!isset($coverageData[$line])) {
                            continue;
                        }
                        $methodLineElement = $document->createElement('line');

                        $methodLineElement->setAttribute('number', (string) $line);
                        $methodLineElement->setAttribute('hits', (string) array_sum($coverageData[$line]));

                        $methodLinesElement->appendChild($methodLineElement);

                        $classLineElement = $methodLineElement->cloneNode();

                        $classLinesElement->appendChild($classLineElement);
                    }

                    $methodsElement->appendChild($methodElement);
                }
            }

            if ($item->numberOfFunctions() === 0) {
                $packageElement->setAttribute('complexity', (string) $packageComplexity);

                continue;
            }

            $functionsComplexity      = 0;
            $functionsLinesValid      = 0;
            $functionsLinesCovered    = 0;
            $functionsBranchesValid   = 0;
            $functionsBranchesCovered = 0;

            $classElement = $document->createElement('class');
            $classElement->setAttribute('name', $this->ensureUtf8(basename($item->pathAsString())));
            $classElement->setAttribute('filename', $this->ensureUtf8($this->relativePath($item, $report)));

            $methodsElement = $document->createElement('methods');

            $classElement->appendChild($methodsElement);

            $classLinesElement = $document->createElement('lines');

            $classElement->appendChild($classLinesElement);

            $functions = $item->functions();

            foreach ($functions as $functionName => $function) {
                if ($function->executableLines === 0) {
                    continue;
                }

                $complexity          += $function->ccn;
                $packageComplexity   += $function->ccn;
                $functionsComplexity += $function->ccn;

                $linesValid   = $function->executableLines;
                $linesCovered = $function->executedLines;
                $lineRate     = $linesCovered / $linesValid;

                $functionsLinesValid   += $linesValid;
                $functionsLinesCovered += $linesCovered;

                $branchesValid   = $function->executableBranches;
                $branchesCovered = $function->executedBranches;
                $branchRate      = $this->rate($branchesCovered, $branchesValid);

                $functionsBranchesValid   += $branchesValid;
                $functionsBranchesCovered += $branchesValid;

                $methodElement = $document->createElement('method');

                $methodElement->setAttribute('name', $this->ensureUtf8($functionName));
                $methodElement->setAttribute('signature', $this->ensureUtf8($function->signature));
                $methodElement->setAttribute('line-rate', (string) $lineRate);
                $methodElement->setAttribute('branch-rate', (string) $branchRate);
                $methodElement->setAttribute('complexity', (string) $function->ccn);

                $methodLinesElement = $document->createElement('lines');

                $methodElement->appendChild($methodLinesElement);

                foreach (range($function->startLine, $function->endLine) as $line) {
                    if (!isset($coverageData[$line])) {
                        continue;
                    }
                    $methodLineElement = $document->createElement('line');

                    $methodLineElement->setAttribute('number', (string) $line);
                    $methodLineElement->setAttribute('hits', (string) array_sum($coverageData[$line]));

                    $methodLinesElement->appendChild($methodLineElement);

                    $classLineElement = $methodLineElement->cloneNode();

                    $classLinesElement->appendChild($classLineElement);
                }

                $methodsElement->appendChild($methodElement);
            }

            $packageElement->setAttribute('complexity', (string) $packageComplexity);

            if ($functionsLinesValid === 0) {
                continue;
            }

            $lineRate   = $functionsLinesCovered / $functionsLinesValid;
            $branchRate = $this->rate($functionsBranchesCovered, $functionsBranchesValid);

            $classElement->setAttribute('line-rate', (string) $lineRate);
            $classElement->setAttribute('branch-rate', (string) $branchRate);
            $classElement->setAttribute('complexity', (string) $functionsComplexity);

            $classesElement->appendChild($classElement);
        }

        $coverageElement->setAttribute('complexity', (string) $complexity);

        $buffer = Xml::asString($document);

        if ($target !== null) {
            Filesystem::write($target, $buffer);
        }

        return $buffer;
    }

    /**
     * The path of a file, relative to the directory the report is for.
     */
    private function relativePath(File $file, Directory $report): string
    {
        $prefix = $report->pathAsString();

        // The path of the root directory already ends with the directory separator
        if (!str_ends_with($prefix, DIRECTORY_SEPARATOR)) {
            $prefix .= DIRECTORY_SEPARATOR;
        }

        $path = $file->pathAsString();

        if (str_starts_with($path, $prefix)) {
            return substr($path, strlen($prefix));
        }

        return $path;
    }

    private function rate(int $covered, int $valid): float
    {
        if ($valid === 0) {
            return 0.0;
        }

        return $covered / $valid;
    }
}
