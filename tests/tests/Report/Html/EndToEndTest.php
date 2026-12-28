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
use const PHP_EOL;
use function file_get_contents;
use function file_put_contents;
use function iterator_count;
use function mkdir;
use function sprintf;
use function str_replace;
use function substr_count;
use FilesystemIterator;
use RegexIterator;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\StaticAnalysis\FileAnalyser;
use SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingSourceAnalyser;
use SebastianBergmann\CodeCoverage\TestCase;

final class EndToEndTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->removeTemporaryFiles();
    }

    public function testLineCoverageForBankAccountTest(): void
    {
        $expectedFilesPath = TEST_FILES_PATH . 'Report' . DIRECTORY_SEPARATOR . 'HTML' . DIRECTORY_SEPARATOR . 'CoverageForBankAccount';

        $report = new Facade;
        $report->process($this->getLineCoverageForBankAccount(), TEST_FILES_PATH . 'tmp');

        $this->assertFilesEquals($expectedFilesPath, TEST_FILES_PATH . 'tmp');
    }

    public function testPathCoverageForBankAccountTest(): void
    {
        $this->markTestIncomplete('This test fails after https://github.com/sebastianbergmann/php-code-coverage/pull/1037 and I have not figured out how to update it.');

        /** @phpstan-ignore deadCode.unreachable */
        $expectedFilesPath = TEST_FILES_PATH . 'Report' . DIRECTORY_SEPARATOR . 'HTML' . DIRECTORY_SEPARATOR . 'PathCoverageForBankAccount';

        $report = new Facade;
        $report->process($this->getPathCoverageForBankAccount(), TEST_FILES_PATH . 'tmp');

        $this->assertFilesEquals($expectedFilesPath, TEST_FILES_PATH . 'tmp');
    }

    public function testPathCoverageForSourceWithoutNamespace(): void
    {
        $expectedFilesPath = TEST_FILES_PATH . 'Report' . DIRECTORY_SEPARATOR . 'HTML' . DIRECTORY_SEPARATOR . 'PathCoverageForSourceWithoutNamespace';

        $report = new Facade;
        $report->process($this->getPathCoverageForSourceWithoutNamespace(), TEST_FILES_PATH . 'tmp');

        $this->assertFilesEquals($expectedFilesPath, TEST_FILES_PATH . 'tmp');
    }

    public function testForFileWithIgnoredLines(): void
    {
        $expectedFilesPath = TEST_FILES_PATH . 'Report' . DIRECTORY_SEPARATOR . 'HTML' . DIRECTORY_SEPARATOR . 'CoverageForFileWithIgnoredLines';

        $report = new Facade;
        $report->process($this->getCoverageForFileWithIgnoredLines(), TEST_FILES_PATH . 'tmp');

        $this->assertFilesEquals($expectedFilesPath, TEST_FILES_PATH . 'tmp');
    }

    public function testForClassWithAnonymousFunction(): void
    {
        $expectedFilesPath = TEST_FILES_PATH . 'Report' . DIRECTORY_SEPARATOR . 'HTML' . DIRECTORY_SEPARATOR . 'CoverageForClassWithAnonymousFunction';

        $report = new Facade;
        $report->process($this->getCoverageForClassWithAnonymousFunction(), TEST_FILES_PATH . 'tmp');

        $this->assertFilesEquals($expectedFilesPath, TEST_FILES_PATH . 'tmp');
    }

    public function testHtmlSpecialCharactersInFileAndDirectoryNamesAreEncoded(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('The filesystem on Windows does not allow "<", ">" or \'"\' in file or directory names');
        }

        $source = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'encoding-source';
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'encoding-report';
        $file   = $source . DIRECTORY_SEPARATOR . 'Resource <X & Y>.php';
        $nested = $source . DIRECTORY_SEPARATOR . 'Group <A & B>' . DIRECTORY_SEPARATOR . 'inner.php';

        mkdir($source . DIRECTORY_SEPARATOR . 'Group <A & B>', 0o777, true);
        file_put_contents($file, "<?php function f() { return 1; }\n");
        file_put_contents($nested, "<?php function g() { return 2; }\n");

        $analyser  = new FileAnalyser(new ParsingSourceAnalyser, false, false);
        $processed = new ProcessedCodeCoverageData;

        foreach ([$file, $nested] as $path) {
            $processed->initializeUnseenData(RawCodeCoverageData::fromUncoveredFile($path, $analyser));
        }

        $coverage = new CodeCoverage($this->createStub(Driver::class), new Filter);
        $coverage->setData($processed);

        (new Facade)->process($coverage, $target);

        $index = file_get_contents($target . DIRECTORY_SEPARATOR . 'index.html');

        $this->assertStringContainsString('Resource &lt;X &amp; Y&gt;.php', $index);
        $this->assertStringContainsString('Group &lt;A &amp; B&gt;', $index);
        $this->assertStringNotContainsString('Resource <X & Y>.php', $index);
        $this->assertStringNotContainsString('Group <A & B>', $index);
    }

    public function testHtmlSpecialCharactersInFileNamesAreEncodedInLinksOnDashboard(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('The filesystem on Windows does not allow "<", ">" or \'"\' in file or directory names');
        }

        $source = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'encoding-source';
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'encoding-report';
        $file   = $source . DIRECTORY_SEPARATOR . 'x"><img src=x onerror=alert(1)>.php';

        mkdir($source, 0o777, true);
        file_put_contents($file, "<?php\nclass C\n{\n    public function m(\$a)\n    {\n        if (\$a) {\n            return 1;\n        }\n\n        return 2;\n    }\n}\n");

        $processed = new ProcessedCodeCoverageData;

        $processed->initializeUnseenData(
            RawCodeCoverageData::fromUncoveredFile(
                $file,
                new FileAnalyser(new ParsingSourceAnalyser, false, false),
            ),
        );

        $coverage = new CodeCoverage($this->createStub(Driver::class), new Filter);
        $coverage->setData($processed);

        (new Facade)->process($coverage, $target);

        $dashboard = file_get_contents($target . DIRECTORY_SEPARATOR . 'dashboard.html');

        // Least tested classes and methods as well as project risks for classes and methods
        $this->assertSame(4, substr_count($dashboard, '<a href="x&quot;&gt;&lt;img src=x onerror=alert(1)&gt;.php.html#'));
        $this->assertStringNotContainsString('<a href="x"', $dashboard);
    }

    public function testNameOfFileOrDirectoryIsNotUsedAsSchemeOfLink(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('The filesystem on Windows does not allow ":" or "<" in file or directory names');
        }

        $source = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'scheme-source';
        $target = TEST_FILES_PATH . 'tmp' . DIRECTORY_SEPARATOR . 'scheme-report';
        $nested = $source . DIRECTORY_SEPARATOR . 'javascript:alert(2)<!--';

        $files = [
            'A' => $source . DIRECTORY_SEPARATOR . 'javascript:alert(1)<!--.php',
            'B' => $nested . DIRECTORY_SEPARATOR . 'javascript:alert(3)<!--.php',
            'C' => $nested . DIRECTORY_SEPARATOR . 'javascript:alert(4)<!--.php',
        ];

        mkdir($nested, 0o777, true);

        $analyser  = new FileAnalyser(new ParsingSourceAnalyser, false, false);
        $processed = new ProcessedCodeCoverageData;

        foreach ($files as $className => $file) {
            file_put_contents($file, sprintf("<?php\nclass %s\n{\n    public function m(\$a)\n    {\n        if (\$a) {\n            return 1;\n        }\n\n        return 2;\n    }\n}\n", $className));

            $processed->initializeUnseenData(RawCodeCoverageData::fromUncoveredFile($file, $analyser));
        }

        $coverage = new CodeCoverage($this->createStub(Driver::class), new Filter);
        $coverage->setData($processed);

        (new Facade)->process($coverage, $target);

        $index       = file_get_contents($target . DIRECTORY_SEPARATOR . 'index.html');
        $nestedIndex = file_get_contents($target . DIRECTORY_SEPARATOR . 'javascript_alert(2)<!--' . DIRECTORY_SEPARATOR . 'index.html');

        $this->assertNotFalse($index);
        $this->assertNotFalse($nestedIndex);
        $this->assertStringContainsString('<a href="javascript_alert(1)&lt;!--.php.html">javascript:alert(1)&lt;!--.php</a>', $index);
        $this->assertStringContainsString('<a href="javascript_alert(2)&lt;!--/index.html">javascript:alert(2)&lt;!--</a>', $index);
        $this->assertStringContainsString('<a href="javascript_alert(3)&lt;!--.php.html">javascript:alert(3)&lt;!--.php</a>', $nestedIndex);
        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'javascript_alert(1)<!--.php.html');
        $this->assertFileExists($target . DIRECTORY_SEPARATOR . 'javascript_alert(2)<!--' . DIRECTORY_SEPARATOR . 'javascript_alert(3)<!--.php.html');

        foreach ([$target, $target . DIRECTORY_SEPARATOR . 'javascript_alert(2)<!--'] as $directory) {
            foreach (['index.html', 'dashboard.html'] as $page) {
                $html = file_get_contents($directory . DIRECTORY_SEPARATOR . $page);

                $this->assertNotFalse($html);
                $this->assertStringNotContainsString('"javascript:', $html);
            }
        }
    }

    private function assertFilesEquals(string $expectedFilesPath, string $actualFilesPath): void
    {
        $expectedFilesIterator = new FilesystemIterator($expectedFilesPath);
        $actualFilesIterator   = new RegexIterator(new FilesystemIterator($actualFilesPath), '/.html/');

        $this->assertSame(
            iterator_count($expectedFilesIterator),
            iterator_count($actualFilesIterator),
            'Generated files and expected files not match',
        );

        foreach ($expectedFilesIterator as $fileInfo) {
            /* @var \SplFileInfo $fileInfo */
            $filename = $fileInfo->getFilename();

            $actualFile = $actualFilesPath . DIRECTORY_SEPARATOR . $filename;

            $this->assertFileExists($actualFile);

            $this->assertStringMatchesFormatFile(
                $fileInfo->getPathname(),
                str_replace(PHP_EOL, "\n", file_get_contents($actualFile)),
                "{$filename} not match",
            );
        }
    }
}
