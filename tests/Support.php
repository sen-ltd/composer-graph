<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests;

final class Support
{
    public static function fixture(string $name): string
    {
        return __DIR__ . '/fixtures/' . $name . '/composer.lock';
    }
}
