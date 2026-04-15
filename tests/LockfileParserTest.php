<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\LockfileParser;

final class LockfileParserTest extends TestCase
{
    public function testParsesSimpleFixture(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('simple'));
        $this->assertCount(3, $lock->packages);
        $this->assertNotNull($lock->get('acme/app-core'));
        $this->assertSame('1.2.0', $lock->get('acme/app-core')->version);
        $this->assertArrayHasKey('psr/log', $lock->get('acme/app-core')->require);
    }

    public function testParsesDevFixture(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $this->assertCount(4, $lock->packages);
        $this->assertFalse($lock->get('acme/lib')->isDev);
        $this->assertTrue($lock->get('phpunit/phpunit')->isDev);
        $this->assertCount(2, $lock->runtime());
        $this->assertCount(2, $lock->dev());
    }

    public function testParsesPlatformRequirements(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $this->assertSame('>=8.2', $lock->platform['php']);
        $this->assertSame('*', $lock->platformDev['ext-mbstring']);
    }

    public function testParsesCircularFixtureIncludingReplaces(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('circular'));
        $this->assertCount(4, $lock->packages);
        $replacer = $lock->get('acme/replacer');
        $this->assertNotNull($replacer);
        $this->assertArrayHasKey('psr/log-implementation', $replacer->replace);
    }

    public function testThrowsOnMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        LockfileParser::parseFile('/nonexistent/composer.lock');
    }

    public function testThrowsOnInvalidJson(): void
    {
        $this->expectException(\RuntimeException::class);
        LockfileParser::parseString('{ not json');
    }

    public function testThrowsOnNonObjectRoot(): void
    {
        $this->expectException(\RuntimeException::class);
        LockfileParser::parseString('42');
    }

    public function testIgnoresPackagesWithoutName(): void
    {
        $lock = LockfileParser::parseString(json_encode([
            'packages' => [
                ['name' => 'good/one', 'version' => '1.0.0'],
                ['version' => '1.0.0'], // missing name
            ],
            'packages-dev' => [],
        ]));
        $this->assertCount(1, $lock->packages);
    }
}
