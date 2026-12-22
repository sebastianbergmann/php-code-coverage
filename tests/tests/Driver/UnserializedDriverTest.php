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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\CodeCoverageCannotBeCollectedException;

#[CoversClass(UnserializedDriver::class)]
#[CoversClass(CodeCoverageCannotBeCollectedException::class)]
#[Small]
final class UnserializedDriverTest extends TestCase
{
    public function testKeepsWhatIsKnownAboutTheDriver(): void
    {
        $driver = UnserializedDriver::from($this->driver());

        $this->assertSame('Driver', $driver->name());
        $this->assertSame('1.0.0', $driver->version());
        $this->assertSame(Granularity::LineBranchAndPath, $driver->granularity());
        $this->assertTrue($driver->collectsHitCounts());
        $this->assertFalse($driver->linesDependOnCompilation());
    }

    public function testIsNotWrappedAgain(): void
    {
        $driver = UnserializedDriver::from($this->driver());

        $this->assertSame($driver, UnserializedDriver::from($driver));
    }

    public function testCannotStartCollectingCodeCoverage(): void
    {
        $this->expectException(CodeCoverageCannotBeCollectedException::class);

        UnserializedDriver::from($this->driver())->start();
    }

    public function testCannotStopCollectingCodeCoverage(): void
    {
        $this->expectException(CodeCoverageCannotBeCollectedException::class);

        UnserializedDriver::from($this->driver())->stop();
    }

    private function driver(): Driver
    {
        $driver = $this->createStub(Driver::class);

        $driver->method('name')->willReturn('Driver');
        $driver->method('version')->willReturn('1.0.0');
        $driver->method('granularity')->willReturn(Granularity::LineBranchAndPath);
        $driver->method('collectsHitCounts')->willReturn(true);
        $driver->method('linesDependOnCompilation')->willReturn(false);

        return $driver;
    }
}
