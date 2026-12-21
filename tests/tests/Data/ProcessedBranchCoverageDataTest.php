<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\Data;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessedBranchCoverageData::class)]
#[Small]
final class ProcessedBranchCoverageDataTest extends TestCase
{
    public function testCanBeCreatedFromXdebugCoverage(): void
    {
        $data = ProcessedBranchCoverageData::fromXdebugCoverage(
            [
                'op_start'   => 0,
                'op_end'     => 5,
                'line_start' => 11,
                'line_end'   => 12,
                'hit'        => 1,
                'out'        => [0 => 6, 1 => 8],
                'out_hit'    => [0 => 0, 1 => 1],
            ],
        );

        $this->assertSame(0, $data->op_start);
        $this->assertSame(5, $data->op_end);
        $this->assertSame(11, $data->line_start);
        $this->assertSame(12, $data->line_end);
        $this->assertSame([], $data->hit);
        $this->assertSame([0 => 6, 1 => 8], $data->out);

        // which edges were taken is recorded together with the hits of the branch
        $this->assertSame([0 => 0, 1 => 0], $data->out_hit);
    }

    public function testHasNoDescriptionInTermsOfTheSourceCodeWhenTheDriverDoesNotProvideOne(): void
    {
        $data = ProcessedBranchCoverageData::fromXdebugCoverage(
            [
                'op_start'   => 0,
                'op_end'     => 5,
                'line_start' => 11,
                'line_end'   => 12,
                'hit'        => 1,
                'out'        => [],
                'out_hit'    => [],
            ],
        );

        $this->assertNull($data->source);
    }

    public function testKeepsTheDescriptionInTermsOfTheSourceCodeThatTheDriverProvides(): void
    {
        $source = ['start' => 120, 'end' => 133, 'outcome' => 'false'];

        $data = ProcessedBranchCoverageData::fromXdebugCoverage(
            [
                'op_start'   => 0,
                'op_end'     => 0,
                'line_start' => 11,
                'line_end'   => 11,
                'hit'        => 0,
                'out'        => [],
                'out_hit'    => [],
                'source'     => $source,
            ],
        );

        $this->assertSame($source, $data->source);

        $data->recordHit(0, 1, []);

        $this->assertSame($source, $data->withRemappedTestIndexes([0 => 1])->source);
        $this->assertSame($source, $data->merge(new ProcessedBranchCoverageData(0, 0, 11, 11, [1 => 1], [], []))->source);
        $this->assertSame($source, new ProcessedBranchCoverageData(0, 0, 11, 11, [1 => 1], [], [])->merge($data)->source);
    }

    public function testRecordHitRecordsTraversalCountForTestCase(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [], []);

        $data->recordHit(0, 3, []);

        $this->assertSame([0 => 3], $data->hit);
    }

    public function testRecordHitAccumulatesTraversalCountsForTestCase(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [], []);

        $data->recordHit(0, 3, []);
        $data->recordHit(0, 2, []);

        $this->assertSame([0 => 5], $data->hit);
    }

    public function testRecordHitRecordsEdgesThatWereTaken(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [0 => 6, 1 => 8], [0 => 0, 1 => 0]);

        $data->recordHit(0, 1, [0 => 1, 1 => 0]);

        $this->assertSame([0 => 1, 1 => 0], $data->out_hit);
    }

    public function testRecordHitAccumulatesEdgesThatWereTakenAcrossTestCases(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [0 => 6, 1 => 8], [0 => 0, 1 => 0]);

        $data->recordHit(0, 1, [0 => 1, 1 => 0]);
        $data->recordHit(1, 1, [0 => 0, 1 => 1]);

        $this->assertSame([0 => 1, 1 => 1], $data->out_hit);
    }

    public function testRecordHitIgnoresEdgesTheBranchDoesNotHave(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [0 => 6], [0 => 0]);

        $data->recordHit(0, 1, [0 => 1, 1 => 1]);

        $this->assertSame([0 => 1], $data->out_hit);
    }

    public function testMergeReturnsSelfWhenOtherHasNoHits(): void
    {
        $data  = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1], [], []);
        $other = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [], []);

        $this->assertSame($data, $data->merge($other));
    }

    public function testMergeCombinesHits(): void
    {
        $data  = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1], [], []);
        $other = new ProcessedBranchCoverageData(0, 5, 11, 12, [1 => 2], [], []);

        $merged = $data->merge($other);

        $this->assertNotSame($data, $merged);
        $this->assertSame([0 => 1, 1 => 2], $merged->hit);
    }

    public function testMergeKeepsHighestTraversalCountPerTestCase(): void
    {
        $data  = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 2], [], []);
        $other = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 2, 1 => 3], [], []);

        $merged = $data->merge($other);

        $this->assertSame([0 => 2, 1 => 3], $merged->hit);
    }

    public function testMergeCombinesEdgesThatWereTaken(): void
    {
        $data  = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1], [0 => 6, 1 => 8], [0 => 1, 1 => 0]);
        $other = new ProcessedBranchCoverageData(0, 5, 11, 12, [1 => 1], [0 => 6, 1 => 8], [0 => 0, 1 => 1]);

        $this->assertSame([0 => 1, 1 => 1], $data->merge($other)->out_hit);
        $this->assertSame([0 => 1, 1 => 1], $other->merge($data)->out_hit);

        // the operands are not changed
        $this->assertSame([0 => 1, 1 => 0], $data->out_hit);
        $this->assertSame([0 => 0, 1 => 1], $other->out_hit);
    }

    public function testMergeIgnoresEdgesThatDoNotLeadToTheSameBranch(): void
    {
        $data  = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1], [0 => 6, 1 => 8], [0 => 1, 1 => 0]);
        $other = new ProcessedBranchCoverageData(0, 5, 11, 12, [1 => 1], [0 => 6, 1 => 9, 2 => 10], [0 => 0, 1 => 1, 2 => 1]);

        $this->assertSame([0 => 1, 1 => 0], $data->merge($other)->out_hit);
    }

    public function testRemappingTestIndexesReturnsSelfWhenThereAreNoHits(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [], [], []);

        $this->assertSame($data, $data->withRemappedTestIndexes([0 => 1]));
    }

    public function testRemapsTestIndexesOfHits(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1, 1 => 2], [0 => 6], [0 => 1]);

        $remapped = $data->withRemappedTestIndexes([0 => 2, 1 => 3]);

        $this->assertNotSame($data, $remapped);
        $this->assertSame([2 => 1, 3 => 2], $remapped->hit);
        $this->assertSame(0, $remapped->op_start);
        $this->assertSame(5, $remapped->op_end);
        $this->assertSame(11, $remapped->line_start);
        $this->assertSame(12, $remapped->line_end);
        $this->assertSame([0 => 6], $remapped->out);
        $this->assertSame([0 => 1], $remapped->out_hit);
    }

    public function testKeepsTestIndexesOfHitsThatAreNotRemapped(): void
    {
        $data = new ProcessedBranchCoverageData(0, 5, 11, 12, [0 => 1, 1 => 2], [], []);

        $remapped = $data->withRemappedTestIndexes([0 => 2]);

        $this->assertSame([2 => 1, 1 => 2], $remapped->hit);
    }
}
