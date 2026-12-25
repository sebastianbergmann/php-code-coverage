<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\StaticAnalysis;

use const DIRECTORY_SEPARATOR;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function fopen;
use function glob;
use function mkdir;
use function serialize;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(CachingSourceAnalyser::class)]
#[UsesClass(ParsingSourceAnalyser::class)]
#[UsesClass(CodeUnitFindingVisitor::class)]
#[UsesClass(IgnoredLinesFindingVisitor::class)]
#[Small]
final class CachingSourceAnalyserTest extends SourceAnalyserTestCase
{
    public function testDoesNotWriteToCacheFileThatAnotherProcessMayBeReading(): void
    {
        $directory = $this->emptyCacheDirectory();
        $analyser  = new CachingSourceAnalyser($directory, new ParsingSourceAnalyser);
        $file      = TEST_FILES_PATH . 'source_without_ignore.php';
        $source    = file_get_contents($file);

        $analyser->analyse($file, $source, true, true);

        $cacheFiles = glob($directory . DIRECTORY_SEPARATOR . '*');

        $this->assertCount(1, $cacheFiles);

        // A cache file without an analysis result is written again
        $unusableContent = serialize(false);

        file_put_contents($cacheFiles[0], $unusableContent);

        $handle = fopen($cacheFiles[0], 'rb');

        $analyser->analyse($file, $source, true, true);

        $this->assertSame(2, $analyser->cacheMisses());
        $this->assertSame($unusableContent, stream_get_contents($handle));

        fclose($handle);

        $this->assertSame($cacheFiles, glob($directory . DIRECTORY_SEPARATOR . '*'));
    }

    public function testAnalysesSourceCodeWhenCacheFileCannotBeReplaced(): void
    {
        $directory = $this->emptyCacheDirectory();
        $analyser  = new CachingSourceAnalyser($directory, new ParsingSourceAnalyser);
        $file      = TEST_FILES_PATH . 'source_without_ignore.php';
        $source    = file_get_contents($file);

        $expected = $analyser->analyse($file, $source, true, true);

        $cacheFiles = glob($directory . DIRECTORY_SEPARATOR . '*');

        $this->assertCount(1, $cacheFiles);

        // A file cannot replace a directory
        unlink($cacheFiles[0]);
        mkdir($cacheFiles[0]);

        $this->assertEquals($expected, $analyser->analyse($file, $source, true, true));
        $this->assertSame(2, $analyser->cacheMisses());
        $this->assertSame($cacheFiles, glob($directory . DIRECTORY_SEPARATOR . '*'));
    }

    protected function analyser(): SourceAnalyser
    {
        return new CachingSourceAnalyser(
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-code-coverage-tests-for-static-analysis',
            new ParsingSourceAnalyser,
        );
    }

    /**
     * @return non-empty-string
     */
    private function emptyCacheDirectory(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-code-coverage-caching-test-' . uniqid();
    }
}
