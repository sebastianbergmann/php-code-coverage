<?php declare(strict_types=1);

function returnsNowdoc(): string
{
    return <<<'TEXT'

        Second line.

        Fourth line.
        TEXT;
}

function returnsHeredoc(): string
{
    return <<<TEXT

        Second line.
        TEXT;
}

function returnsHeredocWithVariable(string $value): string
{
    return <<<TEXT

        Second $value line.

        Fourth line.
        TEXT;
}

function assignsNowdoc(): string
{
    $value = <<<'TEXT'

        Second line.
        TEXT;

    return $value;
}

function returnsQuotedString(): string
{
    return '

        Third line.';
}

final class ClassWithNowdoc
{
    public const string TEXT = <<<'TEXT'

        Second line.
        TEXT;
}
