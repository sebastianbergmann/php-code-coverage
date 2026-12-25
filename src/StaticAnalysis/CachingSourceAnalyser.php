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
use function bin2hex;
use function file_get_contents;
use function file_put_contents;
use function hash;
use function implode;
use function is_file;
use function random_bytes;
use function rename;
use function serialize;
use function unlink;
use function unserialize;
use Generator;
use SebastianBergmann\CodeCoverage\Util\Filesystem;
use SebastianBergmann\CodeCoverage\Util\PhpParserVersion;
use SebastianBergmann\CodeCoverage\Version;

/**
 * @internal This interface is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final class CachingSourceAnalyser implements SourceAnalyser
{
    /**
     * Version of the on-disk format of the serialized AnalysisResult objects.
     *
     * This must be incremented whenever the shape of AnalysisResult (or a value
     * object it aggregates) changes, so that cache entries written by a build
     * that reports the same Version::id() (for instance two snapshots of the
     * same development branch installed without git metadata) cannot be
     * misread after such a change.
     */
    private const int CACHE_FORMAT_VERSION = 5;

    /**
     * @var non-empty-string
     */
    private readonly string $directory;
    private readonly SourceAnalyser $sourceAnalyser;
    private readonly string $cacheKeyComponent;

    /**
     * @var non-negative-int
     */
    private int $cacheHits = 0;

    /**
     * @var non-negative-int
     */
    private int $cacheMisses = 0;

    /**
     * @param non-empty-string $directory
     * @param string           $cacheKeyComponent distinguishes the results of source analysers that analyse code differently, see ExecutableLinesClassifier::cacheKey()
     */
    public function __construct(string $directory, SourceAnalyser $sourceAnalyser, string $cacheKeyComponent = '')
    {
        Filesystem::createDirectory($directory);

        $this->directory         = $directory;
        $this->sourceAnalyser    = $sourceAnalyser;
        $this->cacheKeyComponent = $cacheKeyComponent;
    }

    /**
     * @param non-empty-string $sourceCodeFile
     */
    public function analyse(string $sourceCodeFile, string $sourceCode, bool $useAnnotationsForIgnoringCode, bool $ignoreDeprecatedCode): AnalysisResult
    {
        $cacheFile = $this->cacheFile(
            $sourceCode,
            $useAnnotationsForIgnoringCode,
            $ignoreDeprecatedCode,
        );

        $cachedAnalysisResult = $this->read($cacheFile);

        if ($cachedAnalysisResult !== false) {
            $this->cacheHits++;

            return $cachedAnalysisResult;
        }

        $this->cacheMisses++;

        $analysisResult = $this->sourceAnalyser->analyse(
            $sourceCodeFile,
            $sourceCode,
            $useAnnotationsForIgnoringCode,
            $ignoreDeprecatedCode,
        );

        // A degraded analysis result for a file that could not be parsed is
        // only cached when the version of PHP-Parser is exactly known: the
        // version is part of the cache key, so a PHP-Parser upgrade that adds
        // support for the syntax that could not be parsed invalidates the
        // cache entry. When the version is not exactly known, a cached
        // degraded result could outlive such an upgrade.
        if ($analysisResult->wasParsed() || PhpParserVersion::isExact()) {
            $this->write($cacheFile, $analysisResult);
        }

        return $analysisResult;
    }

    /**
     * Yields the given files for which no result of their analysis is cached.
     *
     * @param iterable<non-empty-string> $sourceCodeFiles
     *
     * @return Generator<non-empty-string>
     */
    public function uncachedFiles(iterable $sourceCodeFiles, bool $useAnnotationsForIgnoringCode, bool $ignoreDeprecatedCode): Generator
    {
        foreach ($sourceCodeFiles as $sourceCodeFile) {
            $sourceCode = @file_get_contents($sourceCodeFile);

            if ($sourceCode === false ||
                !is_file($this->cacheFile($sourceCode, $useAnnotationsForIgnoringCode, $ignoreDeprecatedCode))) {
                yield $sourceCodeFile;
            }
        }
    }

    /**
     * @return non-negative-int
     */
    public function cacheHits(): int
    {
        return $this->cacheHits;
    }

    /**
     * @return non-negative-int
     */
    public function cacheMisses(): int
    {
        return $this->cacheMisses;
    }

    /**
     * @param non-empty-string $cacheFile
     */
    private function read(string $cacheFile): AnalysisResult|false
    {
        if (!is_file($cacheFile)) {
            return false;
        }

        $data = file_get_contents($cacheFile);

        if ($data === false) {
            return false;
        }

        $result = unserialize(
            $data,
            [
                'allowed_classes' => [
                    AnalysisResult::class,
                    Class_::class,
                    Function_::class,
                    Interface_::class,
                    LinesOfCode::class,
                    Method::class,
                    Trait_::class,
                ],
            ],
        );

        if ($result instanceof AnalysisResult) {
            return $result;
        }

        return false;
    }

    /**
     * The result is written to a temporary file that is then renamed to the
     * cache file, so that another process never reads a result that has only
     * partly been written.
     *
     * Replacing the cache file can fail on Windows while another process reads
     * it. This is not a problem, as the content of both files is the same.
     *
     * @param non-empty-string $cacheFile
     */
    private function write(string $cacheFile, AnalysisResult $result): void
    {
        $temporaryFile = $cacheFile . '.' . bin2hex(random_bytes(8));

        if (file_put_contents($temporaryFile, serialize($result)) === false ||
            !@rename($temporaryFile, $cacheFile)) {
            @unlink($temporaryFile);
        }
    }

    /**
     * @return non-empty-string
     */
    private function cacheFile(string $source, bool $useAnnotationsForIgnoringCode, bool $ignoreDeprecatedCode): string
    {
        $components = [
            $source,
            Version::id(),
            self::CACHE_FORMAT_VERSION,
            PhpParserVersion::id(),
            $useAnnotationsForIgnoringCode,
            $ignoreDeprecatedCode,
        ];

        if ($this->cacheKeyComponent !== '') {
            $components[] = $this->cacheKeyComponent;
        }

        $cacheKey = hash('sha256', implode("\0", $components));

        return $this->directory . DIRECTORY_SEPARATOR . $cacheKey;
    }
}
