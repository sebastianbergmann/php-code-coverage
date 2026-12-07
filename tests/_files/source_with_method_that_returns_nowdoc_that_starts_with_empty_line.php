<?php declare(strict_types=1);
namespace SebastianBergmann\CodeCoverage\TestFixture;

final class ClassWithMethodThatReturnsNowdocThatStartsWithEmptyLine
{
    public function nowdoc(): string
    {
        return <<<'TEXT'

            Second line.
            TEXT;
    }

    public function plain(): string
    {
        return 'First line.';
    }
}
