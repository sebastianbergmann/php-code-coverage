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

use SebastianBergmann\CodeCoverage\CodeCoverageCannotBeCollectedException;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

/**
 * Takes the place of the driver in a CodeCoverage object that is serialized.
 *
 * A driver may hold what cannot be serialized, and is only able to collect code
 * coverage in the process that it was created in. What is known about the
 * driver that was used is still needed to process and to report the data that
 * it collected.
 *
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final class UnserializedDriver extends Driver
{
    /**
     * @var non-empty-string
     */
    private readonly string $name;

    /**
     * @var non-empty-string
     */
    private readonly string $version;
    private readonly bool $collectsHitCounts;
    private readonly bool $linesDependOnCompilation;

    public static function from(Driver $driver): self
    {
        if ($driver instanceof self) {
            return $driver;
        }

        return new self(
            $driver->name(),
            $driver->version(),
            $driver->granularity(),
            $driver->collectsHitCounts(),
            $driver->linesDependOnCompilation(),
        );
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $version
     */
    private function __construct(string $name, string $version, Granularity $granularity, bool $collectsHitCounts, bool $linesDependOnCompilation)
    {
        $this->name                     = $name;
        $this->version                  = $version;
        $this->collectsHitCounts        = $collectsHitCounts;
        $this->linesDependOnCompilation = $linesDependOnCompilation;

        $this->setGranularity($granularity);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function version(): string
    {
        return $this->version;
    }

    /**
     * @throws CodeCoverageCannotBeCollectedException
     */
    public function start(): void
    {
        throw new CodeCoverageCannotBeCollectedException;
    }

    /**
     * @throws CodeCoverageCannotBeCollectedException
     */
    public function stop(): RawCodeCoverageData
    {
        throw new CodeCoverageCannotBeCollectedException;
    }

    public function collectsHitCounts(): bool
    {
        return $this->collectsHitCounts;
    }

    public function linesDependOnCompilation(): bool
    {
        return $this->linesDependOnCompilation;
    }

    protected function canCollectBranchCoverage(): bool
    {
        return true;
    }

    protected function canCollectPathCoverage(): bool
    {
        return true;
    }
}
