<?php declare(strict_types=1);
namespace SebastianBergmann\CodeCoverage\TestFixture;

final class ClassWithMethodThatReturnsNowdoc
{
    public function nowdoc(): string
    {
        return <<<'TEXT'
            First line.
            Second line.
            TEXT;
    }

    public function plain(): string
    {
        return 'First line.';
    }
}
