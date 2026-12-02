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
use const PHP_EOL;
use function file_get_contents;
use function rtrim;
use function str_replace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Medium;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Report\Html\Views;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\Serialization\Unserializer;
use SebastianBergmann\CodeCoverage\TestCase;

#[CoversClass(Facade::class)]
#[Medium]
final class FacadeTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->removeTemporaryFiles();
    }

    public function testCanBeCreatedFromCodeCoverageObject(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());

        $this->assertInstanceOf(Facade::class, $facade);
    }

    public function testCanBeCreatedFromSerializedData(): void
    {
        $serializedFile = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_serialized.php';

        (new Serializer)->serialize($serializedFile, $this->getLineCoverageForBankAccount());

        $serializedData = (new Unserializer)->unserialize($serializedFile);

        $facade = Facade::fromSerializedData($serializedData);

        $this->assertInstanceOf(Facade::class, $facade);
    }

    public function testFromSerializedDataCanRenderText(): void
    {
        $serializedFile = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_serialized.php';

        (new Serializer)->serialize($serializedFile, $this->getLineCoverageForBankAccount());

        $serializedData = (new Unserializer)->unserialize($serializedFile);

        $facade = Facade::fromSerializedData($serializedData);
        $result = $facade->renderText(null);

        $this->assertNotSame('', $result);
        $this->assertStringContainsString('Summary:', $result);
    }

    public function testFromSerializedDataForSingleFileKeepsCoverageOfThatFile(): void
    {
        $serializedFile = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_serialized.php';

        (new Serializer)->serialize($serializedFile, $this->getLineCoverageForBankAccount());

        $serializedData = (new Unserializer)->unserialize($serializedFile);

        $this->assertSame(['BankAccount.php'], $serializedData['codeCoverage']->coveredFiles());

        $summary = Facade::fromSerializedData($serializedData)->summary();

        $this->assertSame(8, $summary->numberOfExecutableLines());
        $this->assertSame(5, $summary->numberOfExecutedLines());
    }

    public function testKnowsFilesThatWereNotFound(): void
    {
        $serializedFile = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_serialized.php';

        (new Serializer)->serialize($serializedFile, $this->getLineCoverageForBankAccount());

        $serializedData = (new Unserializer)->unserialize($serializedFile);

        $this->assertSame([], Facade::fromSerializedData($serializedData)->filesThatWereNotFound());
        $this->assertSame([], Facade::fromObject($this->getLineCoverageForBankAccount())->filesThatWereNotFound());

        $serializedData['basePath'] = DIRECTORY_SEPARATOR . 'does-not-exist';

        $facade = Facade::fromSerializedData($serializedData);

        $this->assertSame(
            [DIRECTORY_SEPARATOR . 'does-not-exist' . DIRECTORY_SEPARATOR . 'BankAccount.php'],
            $facade->filesThatWereNotFound(),
        );

        $this->assertSame(0, $facade->summary()->numberOfExecutableLines());
    }

    public function testSummaryReturnsLineCoverageSummary(): void
    {
        $facade  = Facade::fromObject($this->getLineCoverageForBankAccount());
        $summary = $facade->summary();

        $this->assertInstanceOf(Summary::class, $summary);
        $this->assertSame(8, $summary->numberOfExecutableLines());
        $this->assertSame(5, $summary->numberOfExecutedLines());
        $this->assertEqualsWithDelta(62.50, $summary->lineCoverageAsPercentage(), 0.01);
        $this->assertFalse($summary->hasBranchAndPathCoverage());
    }

    public function testSummaryReturnsPathCoverageSummary(): void
    {
        $facade  = Facade::fromObject($this->getPathCoverageForBankAccount());
        $summary = $facade->summary();

        $this->assertInstanceOf(Summary::class, $summary);
        $this->assertSame(8, $summary->numberOfExecutableLines());
        $this->assertSame(5, $summary->numberOfExecutedLines());
        $this->assertTrue($summary->hasBranchAndPathCoverage());
        $this->assertSame(7, $summary->numberOfExecutableBranches());
        $this->assertSame(3, $summary->numberOfExecutedBranches());
        $this->assertSame(5, $summary->numberOfExecutablePaths());
        $this->assertSame(3, $summary->numberOfExecutedPaths());
    }

    public function testRenderTextReturnsString(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());

        $result = $facade->renderText(null);

        $this->assertStringMatchesFormatFile(
            TEST_FILES_PATH . 'Report/Text/BankAccount-line.txt',
            str_replace(PHP_EOL, "\n", $result),
        );
    }

    public function testRenderTextWritesToFile(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_text.txt';

        $result = $facade->renderText($target);

        $this->assertFileExists($target);

        $contents = file_get_contents($target);

        $this->assertNotFalse($contents);
        $this->assertStringMatchesFormatFile(
            TEST_FILES_PATH . 'Report/Text/BankAccount-line.txt',
            str_replace(PHP_EOL, "\n", $contents),
        );
        $this->assertSame($contents, $result);
    }

    public function testRenderClover(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_clover.xml';

        $facade->renderClover($target, 'BankAccount');

        $this->assertFileExists($target);

        $contents = file_get_contents($target);

        $this->assertNotFalse($contents);
        $this->assertStringMatchesFormatFile(
            TEST_FILES_PATH . 'Report/Clover/BankAccount-line.xml',
            $contents,
        );
    }

    public function testRenderOpenClover(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_openclover.xml';

        $facade->renderOpenClover($target, 'BankAccount');

        $this->assertFileExists($target);

        $contents = file_get_contents($target);

        $this->assertNotFalse($contents);
        $this->assertStringMatchesFormatFile(
            TEST_FILES_PATH . 'Report/OpenClover/BankAccount-line.xml',
            $contents,
        );
    }

    public function testRenderCobertura(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_cobertura.xml';

        $facade->renderCobertura($target);

        $this->assertFileExists($target);

        $contents = file_get_contents($target);

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('<?xml', $contents);
        $this->assertStringContainsString('<coverage', $contents);
    }

    public function testRenderCrap4j(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_crap4j.xml';

        $facade->renderCrap4j($target);

        $this->assertFileExists($target);

        $contents = file_get_contents($target);

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('<?xml', $contents);
        $this->assertStringContainsString('crap_result', $contents);
    }

    public function testRenderHtml(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp';

        $facade->renderHtml($target);

        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'index.html');
        $this->assertDirectoryExists($target);
    }

    public function testRenderHtmlWithOnlyClassView(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp';

        $facade->renderHtml($target, '', null, null, null, Views::OnlyClassView);

        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'index.html');
        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'BankAccount.html');
        $this->assertFileDoesNotExist($target . DIRECTORY_SEPARATOR . 'BankAccount.php.html');
        $this->assertDirectoryDoesNotExist($target . DIRECTORY_SEPARATOR . '_classes');
    }

    public function testRenderJsonl(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp';

        $facade->renderJsonl($target);

        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'meta.json');
        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'coverage.jsonl');
        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'tests.jsonl');
    }

    public function testRenderJsonlThatOnlyReportsGaps(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp';

        $facade->renderJsonl($target, true);

        $this->assertSame(
            '{"file":"BankAccount.php","executable":8,"executed":5,"uncovered":["13-14","16"],"symbols":[{"name":"BankAccount::setBalance","lines":"11-18","state":"uncovered"}]}' . "\n",
            file_get_contents($target . DIRECTORY_SEPARATOR . 'coverage.jsonl'),
        );
    }

    /**
     * Only line 4 of the statement on lines 4 to 8 has code coverage data,
     * line 6 is ignored using an annotation.
     */
    public function testLineThatIsIgnoredIsNotReportedAsLineOfItsStatementForSerializedData(): void
    {
        $serializedFile = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'FacadeTest_serialized.php';

        (new Serializer)->serialize($serializedFile, $this->getLineCoverageForBankAccount());

        $serializedData = (new Unserializer)->unserialize($serializedFile);

        $serializedData['codeCoverage'] = new ProcessedCodeCoverageData;
        $serializedData['codeCoverage']->setLineCoverage(['source_with_ignored_line_of_statement.php' => [4 => []]]);
        $serializedData['basePath'] = rtrim(TEST_FILES_PATH, DIRECTORY_SEPARATOR);

        $target = TEST_FILES_PATH . 'tmp';

        Facade::fromSerializedData($serializedData)->renderJsonl($target);

        $this->assertSame(
            '{"file":"source_with_ignored_line_of_statement.php","executable":1,"executed":0,"uncovered":["4-5","7-8"],"symbols":[{"name":"greet","lines":"2-9","state":"uncovered"}]}' . "\n",
            file_get_contents($target . DIRECTORY_SEPARATOR . 'coverage.jsonl'),
        );
    }

    public function testRenderXml(): void
    {
        $facade = Facade::fromObject($this->getLineCoverageForBankAccount());
        $target = TEST_FILES_PATH . 'tmp';

        $facade->renderXml($target);

        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'index.xml');
        $this->assertDirectoryExists($target);
    }
}
