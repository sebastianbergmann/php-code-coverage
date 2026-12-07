<?php declare(strict_types=1);

function returnsNowdoc(): string
{
    return <<<'TEXT'
        First line.
        Second line.
        Third line.
        TEXT;
}

function returnsHeredoc(): string
{
    return <<<TEXT
        First line.
        Second line.
        Third line.
        TEXT;
}

function returnsNowdocThatStartsOnLineOfItsOwn(): string
{
    return
        <<<'TEXT'
        First line.
        Second line.
        TEXT
    ;
}

function echoesNowdoc(): void
{
    echo <<<'TEXT'
        First line.
        Second line.
        TEXT;
}

function yieldsNowdoc(): Generator
{
    yield <<<'TEXT'
        First line.
        Second line.
        TEXT;
}

function appendsNowdoc(string $value): string
{
    $value .= <<<'TEXT'
        First line.
        Second line.
        TEXT;

    return $value;
}

function concatenatesNowdoc(string $value): string
{
    return $value . <<<'TEXT'
        First line.
        Second line.
        TEXT;
}

function returnsArrayWithNowdoc(): array
{
    return [
        'a' => <<<'TEXT'
            First line.
            Second line.
            TEXT,
        'b' => 1,
    ];
}

function assignsNowdoc(): string
{
    $value = <<<'TEXT'
        First line.
        Second line.
        TEXT;

    return $value;
}

function passesNowdoc(): string
{
    return strtoupper(
        <<<'TEXT'
        First line.
        Second line.
        TEXT
    );
}

function returnsHeredocWithVariable(string $value): string
{
    return <<<TEXT
        First line.
        Second $value line.
        TEXT;
}

function returnsEmptyNowdoc(): string
{
    return <<<'TEXT'
        TEXT;
}

final class ClassWithNowdoc
{
    public const string TEXT = <<<'TEXT'
        First line.
        Second line.
        TEXT;
}
