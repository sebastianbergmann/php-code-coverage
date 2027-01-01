<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Report\Xml;

use function var_export;
use DateTimeImmutable;
use SebastianBergmann\Environment\Runtime;
use XMLWriter;

/**
 * @internal This class is not covered by the backward compatibility promise for phpunit/php-code-coverage
 *
 * @no-named-arguments Parameter names are not covered by the backward compatibility promise for phpunit/php-code-coverage
 */
final readonly class BuildInformation
{
    public function __construct(
        XMLWriter $xmlWriter,
        Runtime $runtime,
        DateTimeImmutable $buildDate,
        string $phpUnitVersion,
        string $coverageVersion,
        string $driverExtensionName,
        string $driverExtensionVersion,
        bool $branchCoverage,
    ) {
        $xmlWriter->startElement('build');
        $xmlWriter->writeAttribute('time', $buildDate->format('D M j G:i:s T Y'));
        $xmlWriter->writeAttribute('phpunit', $phpUnitVersion);
        $xmlWriter->writeAttribute('coverage', $coverageVersion);
        $xmlWriter->writeAttribute('branchCoverage', var_export($branchCoverage, true));

        $xmlWriter->startElement('runtime');
        $xmlWriter->writeAttribute('name', $runtime->getName());
        $xmlWriter->writeAttribute('version', $runtime->getVersion());
        $xmlWriter->writeAttribute('url', $runtime->getVendorUrl());
        $xmlWriter->endElement();

        $xmlWriter->startElement('driver');
        $xmlWriter->writeAttribute('name', $driverExtensionName);
        $xmlWriter->writeAttribute('version', $driverExtensionVersion);
        $xmlWriter->endElement();

        $xmlWriter->endElement();
    }
}
