<?php declare(strict_types=1);
/*
 * This file is part of phpunit/php-code-coverage.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\CodeCoverage\TestFixture;

function foreachLoop(iterable $values): int
{
    $sum = 0;

    foreach ($values as $value) {
        $sum += $value;
    }

    return $sum;
}

function foreachLoopThatIsAlwaysLeftInItsFirstIteration(iterable $values): ?int
{
    foreach ($values as $value) {
        return $value;
    }

    return null;
}

function nestedIfStatements(bool $a, bool $b): int
{
    if ($a) {
        if ($b) {
            return 1;
        }
    }

    return 0;
}
