<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Driver;

use const XDEBUG_CC_BRANCH_CHECK;
use const XDEBUG_CC_DEAD_CODE;
use const XDEBUG_CC_UNUSED;
use const XDEBUG_FILTER_CODE_COVERAGE;
use const XDEBUG_PATH_INCLUDE;
use function array_keys;
use function extension_loaded;
use function get_included_files;
use function in_array;
use function phpversion;
use function version_compare;
use function xdebug_get_code_coverage;
use function xdebug_info;
use function xdebug_set_filter;
use function xdebug_start_code_coverage;
use function xdebug_stop_code_coverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Filter;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @see https://xdebug.org/docs/code_coverage#xdebug_get_code_coverage
 *
 * @phpstan-import-type CodeCoverageWithoutPathCoverageType from RawCodeCoverageData as XdebugCodeCoverageWithoutPathCoverageType
 * @phpstan-import-type CodeCoverageWithPathCoverageType from RawCodeCoverageData as XdebugCodeCoverageWithPathCoverageType
 */
final class XdebugDriver extends Driver
{
    private readonly Filter $filter;

    /**
     * @throws XdebugNotAvailableException
     * @throws XdebugNotEnabledException
     * @throws XdebugVersionNotSupportedException
     */
    public function __construct(Filter $filter)
    {
        $this->ensureXdebugIsAvailable();

        $this->filter = $filter;

        if (!$filter->isEmpty()) {
            xdebug_set_filter(
                XDEBUG_FILTER_CODE_COVERAGE,
                XDEBUG_PATH_INCLUDE,
                (new PathPrefixBuilder)->build($filter->files(), get_included_files()),
            );
        }
    }

    public function start(): void
    {
        $flags = XDEBUG_CC_UNUSED;

        // Xdebug does not have a mode that collects branch coverage
        // without also collecting path coverage
        if ($this->granularity() === Granularity::LineAndBranch ||
            $this->granularity() === Granularity::LineBranchAndPath) {
            $flags |= XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK;
        }

        xdebug_start_code_coverage($flags);
    }

    public function stop(): RawCodeCoverageData
    {
        $data = xdebug_get_code_coverage();

        xdebug_stop_code_coverage();

        if ($this->granularity() === Granularity::LineBranchAndPath) {
            $this->ensureWithPathCoverage($data);

            return RawCodeCoverageData::fromXdebugWithPathCoverage($this->withoutExcludedFiles($data));
        }

        if ($this->granularity() === Granularity::LineAndBranch) {
            $this->ensureWithPathCoverage($data);

            // The path coverage information that Xdebug collects along with the
            // branch coverage information is discarded
            return RawCodeCoverageData::fromXdebugWithBranchCoverage($this->withoutExcludedFiles($data));
        }

        $this->ensureWithoutPathCoverage($data);

        // This line executes after xdebug_get_code_coverage() took the snapshot
        // and can therefore never be attributed to a test
        // @codeCoverageIgnoreStart
        return RawCodeCoverageData::fromLineCoverage($data);
        // @codeCoverageIgnoreEnd
    }

    public function name(): string
    {
        return 'Xdebug';
    }

    public function version(): string
    {
        $version = phpversion('xdebug');

        if ($version === false || $version === '') {
            // @codeCoverageIgnoreStart
            throw new XdebugNotAvailableException;
            // @codeCoverageIgnoreEnd
        }

        return $version;
    }

    protected function canCollectBranchCoverage(): bool
    {
        return true;
    }

    protected function canCollectPathCoverage(): bool
    {
        return true;
    }

    /**
     * Xdebug also reports data for files that are not in the filter, for instance
     * for files that were compiled before the filter was set. This data is removed
     * when the filter is applied. Branch and path coverage data is removed here
     * already because processing it for every test is expensive.
     *
     * @param XdebugCodeCoverageWithPathCoverageType $data
     *
     * @return XdebugCodeCoverageWithPathCoverageType
     */
    private function withoutExcludedFiles(array $data): array
    {
        if ($this->filter->isEmpty()) {
            return $data;
        }

        foreach (array_keys($data) as $file) {
            if ($this->filter->isExcluded($file)) {
                unset($data[$file]);
            }
        }

        return $data;
    }

    /**
     * The shape of the data returned by xdebug_get_code_coverage() is
     * determined by the flags that were passed to xdebug_start_code_coverage()
     * in start(): when XDEBUG_CC_BRANCH_CHECK was set, branch and path coverage
     * are included.
     *
     * @param array<non-empty-string, mixed> $data
     *
     * @phpstan-assert XdebugCodeCoverageWithPathCoverageType $data
     */
    private function ensureWithPathCoverage(array $data): void
    {
    }

    /**
     * @param array<non-empty-string, mixed> $data
     *
     * @phpstan-assert XdebugCodeCoverageWithoutPathCoverageType $data
     *
     * @see ensureWithPathCoverage()
     */
    private function ensureWithoutPathCoverage(array $data): void
    {
    }

    /**
     * @throws XdebugNotAvailableException
     * @throws XdebugNotEnabledException
     * @throws XdebugVersionNotSupportedException
     */
    private function ensureXdebugIsAvailable(): void
    {
        if (!extension_loaded('xdebug')) {
            throw new XdebugNotAvailableException;
        }

        if (!version_compare($this->version(), '3.1', '>=')) {
            throw new XdebugVersionNotSupportedException($this->version());
        }

        if (!in_array('coverage', xdebug_info('mode'), true)) {
            throw new XdebugNotEnabledException;
        }
    }
}
