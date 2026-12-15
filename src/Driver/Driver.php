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

use function sprintf;
use SebastianBergmann\CodeCoverage\BranchCoverageNotSupportedException;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\PathCoverageNotSupportedException;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
abstract class Driver
{
    /**
     * @see http://xdebug.org/docs/code_coverage
     */
    public const int LINE_NOT_EXECUTABLE = -2;

    /**
     * @see http://xdebug.org/docs/code_coverage
     */
    public const int LINE_NOT_EXECUTED = -1;

    /**
     * Minimum value for an executed line. Values greater than or equal to this
     * are hit counts: drivers that count executions report how often the line
     * was executed, drivers that only know whether a line was executed report
     * LINE_EXECUTED.
     *
     * @see http://xdebug.org/docs/code_coverage
     */
    public const int LINE_EXECUTED = 1;

    /**
     * @see http://xdebug.org/docs/code_coverage
     */
    public const int BRANCH_NOT_HIT = 0;

    /**
     * Minimum value for a traversed branch or path. Values greater than or
     * equal to this are traversal counts: drivers that count report how often
     * the branch or path was traversed, drivers that only know whether it was
     * traversed at all report BRANCH_HIT.
     *
     * @see http://xdebug.org/docs/code_coverage
     */
    public const int BRANCH_HIT = 1;

    /**
     * Identifier that is used for the exit of a function where the successors of a
     * branch are listed (XDEBUG_BRANCH_EXIT in xdebug_branch_info.h). The edge that
     * leads to it is not reported as taken, not even when it was taken.
     */
    public const int BRANCH_EXIT     = 2147483645;
    private Granularity $granularity = Granularity::Line;

    public function granularity(): Granularity
    {
        return $this->granularity;
    }

    /**
     * @throws BranchCoverageNotSupportedException
     * @throws PathCoverageNotSupportedException
     */
    public function setGranularity(Granularity $granularity): void
    {
        if (($granularity === Granularity::LineAndBranch || $granularity === Granularity::LineBranchAndPath) &&
            !$this->canCollectBranchCoverage()) {
            throw new BranchCoverageNotSupportedException(
                sprintf('%s does not support branch coverage', $this->nameAndVersion()),
            );
        }

        if ($granularity === Granularity::LineBranchAndPath && !$this->canCollectPathCoverage()) {
            throw new PathCoverageNotSupportedException(
                sprintf('%s does not support path coverage', $this->nameAndVersion()),
            );
        }

        $this->granularity = $granularity;
    }

    /**
     * @return non-empty-string
     */
    abstract public function name(): string;

    /**
     * @return non-empty-string
     */
    abstract public function version(): string;

    public function nameAndVersion(): string
    {
        return $this->name() . ' ' . $this->version();
    }

    abstract public function start(): void;

    abstract public function stop(): RawCodeCoverageData;

    /**
     * Whether this driver reports how often a line was executed (values >= 1
     * in the line coverage data are exact hit counts) or only whether a line
     * was executed at all (values >= 1 mean "executed at least once").
     */
    public function collectsHitCounts(): bool
    {
        return false;
    }

    /**
     * Whether the lines this driver reports depend on how PHP compiled the
     * code: drivers that observe the bytecode PHP executes (Xdebug, PCOV)
     * report the lines that the opcodes of that bytecode are attributed to,
     * and the bytecode PHP generates for the same source code differs with
     * the configuration of OPcache and with which classes are already loaded
     * when a file is compiled. A driver that reports the lines of code that
     * it has instrumented, for instance, does not depend on that.
     *
     * The executable lines are determined from the bytecode of the analysed
     * code, rather than from its syntax, when the lines a driver reports do
     * not depend on how PHP compiled the code, or when PHP compiles the code
     * the same way as that analysis does; see ExecutableLinesClassifier.
     *
     * When the executable lines are determined from the syntax, the lines of
     * a statement share one status, because PHP may attribute the code of one
     * of them to another. A line that is reported as not executed keeps that
     * status when the lines a driver reports do not depend on how PHP
     * compiled the code. Lines that the driver does not report still have the
     * status of the statement.
     */
    public function linesDependOnCompilation(): bool
    {
        return true;
    }

    protected function canCollectBranchCoverage(): bool
    {
        return false;
    }

    protected function canCollectPathCoverage(): bool
    {
        return false;
    }
}
