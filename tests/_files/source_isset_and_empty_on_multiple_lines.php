<?php declare(strict_types=1);

function ifWithIsset(array $map, string $key): string
{
    if (
        isset(
            $map[$key]
        ) === false
    ) {
        return 'missing';
    }

    return 'found';
}

function elseIfWithNegatedEmpty(array $map, string $key): string
{
    if ($key === '') {
        return 'empty key';
    } elseif (
        !empty(
            $map[$key]
        )
    ) {
        return 'found';
    }

    return 'missing';
}

function ifWithIssetWithTwoOperands(array $map, string $key): string
{
    if (isset(
        $map[$key],
        $map[$map[$key]]
    )) {
        return 'found';
    }

    return 'missing';
}
