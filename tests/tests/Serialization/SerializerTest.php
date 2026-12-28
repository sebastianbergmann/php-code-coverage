<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Serialization;

use const DIRECTORY_SEPARATOR;
use function count;
use function fclose;
use function fgets;
use function fopen;
use function realpath;
use function trim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\Attributes\Ticket;
use ReflectionMethod;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\TestCase;

#[CoversClass(Serializer::class)]
#[CoversMethod(CodeCoverage::class, 'driverInformation')]
#[Medium]
final class SerializerTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->removeTemporaryFiles();
    }

    public function testSerializedFileHasSerializationFormatHeaderOnFirstLine(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $file = fopen($target, 'r');

        $this->assertNotFalse($file);

        $firstLine = fgets($file);
        fclose($file);

        $this->assertNotFalse($firstLine);
        $this->assertSame(
            '<?php // phpunit/php-code-coverage serialization format ' . Serializer::SERIALIZATION_FORMAT,
            trim($firstLine),
        );
    }

    public function testSerializedFileIsValidPhp(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('buildInformation', $data);
        $this->assertArrayHasKey('basePath', $data);
        $this->assertArrayHasKey('codeCoverage', $data);
        $this->assertArrayHasKey('testResults', $data);
    }

    public function testSerializedDataHasBasePath(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('basePath', $data);
        $this->assertIsString($data['basePath']);
        $this->assertNotSame('', $data['basePath']);
    }

    public function testSerializedDataPreservesCoverageData(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('basePath', $data);
        $this->assertArrayHasKey('codeCoverage', $data);
        $this->assertIsString($data['basePath']);
        $this->assertInstanceOf(ProcessedCodeCoverageData::class, $data['codeCoverage']);

        $originalFiles   = $coverage->getData()->coveredFiles();
        $serialisedFiles = $data['codeCoverage']->coveredFiles();

        $this->assertCount(count($originalFiles), $serialisedFiles);

        foreach ($serialisedFiles as $i => $relativeFile) {
            $this->assertArrayHasKey($i, $originalFiles);
            $this->assertSame(
                $originalFiles[$i],
                $data['basePath'] . DIRECTORY_SEPARATOR . $relativeFile,
            );
        }
    }

    #[Ticket('https://github.com/sebastianbergmann/php-code-coverage/issues/1408')]
    public function testBasePathDoesNotDependOnWhichFilesWereCovered(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        $coverage->filter()->includeFile(TEST_FILES_PATH . 'filter' . DIRECTORY_SEPARATOR . 'a.php');
        $coverage->excludeUncoveredFiles();

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('basePath', $data);
        $this->assertArrayHasKey('codeCoverage', $data);
        $this->assertInstanceOf(ProcessedCodeCoverageData::class, $data['codeCoverage']);

        $this->assertSame(realpath(TEST_FILES_PATH), $data['basePath']);
        $this->assertSame(['BankAccount.php'], $data['codeCoverage']->coveredFiles());
    }

    public function testWritesDataThatAlreadyIsInTheStructureThatIsSerialized(): void
    {
        $first  = TEST_FILES_PATH . 'tmp/first.php';
        $second = TEST_FILES_PATH . 'tmp/second.php';
        $target = TEST_FILES_PATH . 'tmp/merged.php';

        (new Serializer)->serialize($first, $this->getLineCoverageForBankAccount());
        (new Serializer)->serialize($second, $this->getLineCoverageForBankAccount());

        $merged = (new Merger)->merge([$first, $second]);

        (new Serializer)->write($target, $merged);

        $this->assertEquals($merged, (new Unserializer)->unserialize($target));
    }

    public function testNameOfDataSetCannotAddCodeToTheSerializedFile(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';
        $id       = "Test::test#\nEND_OF_COVERAGE_SERIALIZATION\n. (\$GLOBALS['codeWasExecuted'] = '') . <<<'END_OF_COVERAGE_SERIALIZATION'\n' . (\$GLOBALS['codeWasExecuted'] = '') . '\\";
        $tests    = [$id => ['size' => 'small', 'status' => 'success', 'time' => 0.0]];

        $coverage->setTests($tests);

        (new Serializer)->serialize($target, $coverage);

        $data = (new Unserializer)->unserialize($target);

        $this->assertArrayNotHasKey('codeWasExecuted', $GLOBALS);
        $this->assertSame($tests, $data['testResults']);
    }

    public function testSerializedDataPreservesTestResults(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('testResults', $data);
        $this->assertEquals($coverage->getTests(), $data['testResults']);
    }

    public function testSerializedDataPreservesBuildInformation(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('buildInformation', $data);

        $buildInformation = $data['buildInformation'];

        $this->assertIsArray($buildInformation);
        $this->assertArrayHasKey('timestamp', $buildInformation);
        $this->assertArrayHasKey('runtime', $buildInformation);
        $this->assertArrayHasKey('phpCodeCoverage', $buildInformation);

        $phpCodeCoverage = $buildInformation['phpCodeCoverage'];

        $this->assertIsArray($phpCodeCoverage);
        $this->assertArrayHasKey('serializationFormat', $phpCodeCoverage);
        $this->assertArrayHasKey('driverInformation', $phpCodeCoverage);
        $this->assertSame(Serializer::SERIALIZATION_FORMAT, $phpCodeCoverage['serializationFormat']);
        $this->assertEquals($coverage->driverInformation(), $phpCodeCoverage['driverInformation']);
    }

    public function testSerializedDataHasGranularityTheDriverWasConfiguredWith(): void
    {
        $target = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $this->getLineCoverageForBankAccount());

        $data = (new Unserializer)->unserialize($target);

        $this->assertArrayHasKey('granularity', $data['buildInformation']['phpCodeCoverage']['driverInformation']);
        $this->assertSame('Line', $data['buildInformation']['phpCodeCoverage']['driverInformation']['granularity']);

        (new Serializer)->serialize($target, $this->getPathCoverageForBankAccount());

        $data = (new Unserializer)->unserialize($target);

        $this->assertArrayHasKey('granularity', $data['buildInformation']['phpCodeCoverage']['driverInformation']);
        $this->assertSame('LineBranchAndPath', $data['buildInformation']['phpCodeCoverage']['driverInformation']['granularity']);
    }

    public function testSerializationWorksWhenDataContainsSingleQuotes(): void
    {
        $coverage = $this->getLineCoverageForFileWithEval();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('basePath', $data);
        $this->assertArrayHasKey('codeCoverage', $data);
        $this->assertIsString($data['basePath']);
        $this->assertNotSame('', $data['basePath']);
        $this->assertInstanceOf(ProcessedCodeCoverageData::class, $data['codeCoverage']);
        $this->assertCount(count($coverage->getData()->coveredFiles()), $data['codeCoverage']->coveredFiles());
    }

    public function testSerializedDataIncludesGitInformationWhenRequested(): void
    {
        $coverage = $this->getLineCoverageForBankAccount();
        $target   = TEST_FILES_PATH . 'tmp/serialized.php';

        (new Serializer)->serialize($target, $coverage, true);

        $data = require $target;

        $this->assertIsArray($data);
        $this->assertArrayHasKey('buildInformation', $data);
        $this->assertIsArray($data['buildInformation']);

        if (isset($data['buildInformation']['git'])) {
            $this->assertIsArray($data['buildInformation']['git']);
            $this->assertArrayHasKey('originUrl', $data['buildInformation']['git']);
            $this->assertArrayHasKey('branch', $data['buildInformation']['git']);
            $this->assertArrayHasKey('commit', $data['buildInformation']['git']);
            $this->assertArrayHasKey('isClean', $data['buildInformation']['git']);
            $this->assertArrayHasKey('status', $data['buildInformation']['git']);
        }
    }

    public function testStripPharPrefixRemovesPHPUnitPHARNamespacePrefix(): void
    {
        $method = new ReflectionMethod(Serializer::class, 'stripPharPrefix');

        $serialized = 'O:45:"PHPUnitPHAR\SebastianBergmann\CodeCoverage\Foo":0:{}';
        $expected   = 'O:33:"SebastianBergmann\CodeCoverage\Foo":0:{}';

        $this->assertSame($expected, $method->invoke(new Serializer, $serialized));
    }

    public function testStripPharPrefixHandlesProtectedAndPrivateProperties(): void
    {
        $method = new ReflectionMethod(Serializer::class, 'stripPharPrefix');

        $serialized = 's:50:"' . "\x00" . 'PHPUnitPHAR\SebastianBergmann\CodeCoverage\Foo"';
        $expected   = 's:38:"' . "\x00" . 'SebastianBergmann\CodeCoverage\Foo"';

        $this->assertSame($expected, $method->invoke(new Serializer, $serialized));
    }

    public function testStripPharPrefixHandlesMultipleOccurrences(): void
    {
        $method = new ReflectionMethod(Serializer::class, 'stripPharPrefix');

        $serialized = 'O:16:"PHPUnitPHAR\Foo":1:{s:16:"PHPUnitPHAR\Bar";}';
        $expected   = 'O:4:"Foo":1:{s:4:"Bar";}';

        $this->assertSame($expected, $method->invoke(new Serializer, $serialized));
    }

    public function testStripPharPrefixDoesNotModifyStringsWithoutPrefix(): void
    {
        $method = new ReflectionMethod(Serializer::class, 'stripPharPrefix');

        $serialized = 'O:33:"SebastianBergmann\CodeCoverage\Foo":0:{}';

        $this->assertSame($serialized, $method->invoke(new Serializer, $serialized));
    }
}
