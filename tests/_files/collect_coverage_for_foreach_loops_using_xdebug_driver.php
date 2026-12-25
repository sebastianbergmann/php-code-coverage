<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/*
 * This script collects code coverage data for source_with_foreach_loops.php using
 * XdebugDriver and prints, for each function, the number of branches, edges, and
 * paths that were not covered. It is run in a separate process by XdebugDriverTest
 * because starting and stopping the collection of code coverage data interferes with
 * the collection of code coverage data for this library's own test suite.
 */

use function SebastianBergmann\CodeCoverage\TestFixture\foreachLoop;
use function SebastianBergmann\CodeCoverage\TestFixture\foreachLoopThatIsAlwaysLeftInItsFirstIteration;
use function SebastianBergmann\CodeCoverage\TestFixture\nestedIfStatements;
use SebastianBergmann\CodeCoverage\Driver\Driver;
use SebastianBergmann\CodeCoverage\Driver\Granularity;
use SebastianBergmann\CodeCoverage\Driver\XdebugDriver;
use SebastianBergmann\CodeCoverage\Filter;

require __DIR__ . '/../../vendor/autoload.php';

require __DIR__ . '/source_with_foreach_loops.php';

$empty = $argv[1] === 'object' ? new ArrayIterator([]) : [];

$driver = new XdebugDriver(new Filter);

$driver->setGranularity(Granularity::LineBranchAndPath);

$driver->start();

foreachLoop($empty);
foreachLoopThatIsAlwaysLeftInItsFirstIteration($empty);

if ($argv[2] === 'iterate') {
    foreachLoop([1]);
    foreachLoopThatIsAlwaysLeftInItsFirstIteration([1]);
}

// $a is always true: that the if statement is not entered is not covered
nestedIfStatements(true, true);
nestedIfStatements(true, false);

$data = $driver->stop();

$result = [];

foreach ($data->functionCoverage()[realpath(__DIR__ . '/source_with_foreach_loops.php')] as $name => $function) {
    if ($name === '{main}') {
        continue;
    }

    $result[substr($name, strrpos($name, '\\') + 1)] = [
        'branches' => count(array_filter($function['branches'], static fn (array $branch) => $branch['hit'] < Driver::BRANCH_HIT)),
        'edges'    => array_sum(
            array_map(
                static fn (array $branch) => count(
                    array_filter(
                        $branch['out'],
                        static fn (int $destination, int $edge) => $destination !== Driver::BRANCH_EXIT && ($branch['out_hit'][$edge] ?? 0) === 0,
                        ARRAY_FILTER_USE_BOTH,
                    ),
                ),
                array_filter($function['branches'], static fn (array $branch) => $branch['hit'] >= Driver::BRANCH_HIT),
            ),
        ),
        'paths' => count(array_filter($function['paths'], static fn (array $path) => $path['hit'] < Driver::BRANCH_HIT)),
    ];
}

ksort($result);

print json_encode($result);
