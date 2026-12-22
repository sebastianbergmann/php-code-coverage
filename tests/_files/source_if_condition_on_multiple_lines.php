<?php declare(strict_types=1);

function keywordOnFirstLine(array $map, string $key): string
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

function operatorAndKeywordOnFirstLineOfElseIf(array $map, string $key): string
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

function keywordOnLineOfIf(array $map, string $key): string
{
    if (isset(
        $map[$key],
        $map[$map[$key]]
    )) {
        return 'found';
    }

    return 'missing';
}

function variableOnFirstLine(int $a, int $b): bool
{
    if (
        $a
        === $b
    ) {
        return true;
    }

    return false;
}

function objectOnFirstLine(stdClass $object): bool
{
    if (
        $object
            ->next
    ) {
        return true;
    }

    return false;
}

function callOnFirstLine(array $map, string $key): bool
{
    if (
        array_key_exists(
            $key,
            $map,
        )
    ) {
        return true;
    }

    return false;
}
