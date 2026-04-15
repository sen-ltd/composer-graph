<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\Cli;

final class CliTest extends TestCase
{
    /**
     * @return array{0:int,1:string,2:string}
     */
    private function invoke(array $argv): array
    {
        $out = '';
        $err = '';
        $code = (new Cli())->run(
            $argv,
            function (string $s) use (&$out): void {
                $out .= $s;
            },
            function (string $s) use (&$err): void {
                $err .= $s;
            },
        );
        return [$code, $out, $err];
    }

    public function testHelp(): void
    {
        [$code, $out] = $this->invoke(['--help']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('composer-graph', $out);
        $this->assertStringContainsString('--format', $out);
    }

    public function testVersion(): void
    {
        [$code, $out] = $this->invoke(['--version']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('composer-graph', $out);
    }

    public function testMissingLockfileExits1(): void
    {
        [$code, , $err] = $this->invoke(['/nonexistent']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('composer.lock', $err);
    }

    public function testBadFormatExits2(): void
    {
        [$code] = $this->invoke(['--format', 'xml']);
        $this->assertSame(2, $code);
    }

    public function testUnknownFlagExits2(): void
    {
        [$code] = $this->invoke(['--nope']);
        $this->assertSame(2, $code);
    }

    public function testBadDepthExits2(): void
    {
        [$code] = $this->invoke(['--depth', 'notanumber']);
        $this->assertSame(2, $code);
    }

    public function testSimpleTreeOutput(): void
    {
        [$code, $out] = $this->invoke([dirname(__DIR__) . '/tests/fixtures/simple']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('acme/app-core', $out);
    }

    public function testMermaidOutput(): void
    {
        [$code, $out] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--format',
            'mermaid',
        ]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('graph LR', $out);
    }

    public function testDotOutput(): void
    {
        [$code, $out] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--format',
            'dot',
        ]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('digraph composer', $out);
    }

    public function testStatsFlag(): void
    {
        [$code, $out] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/with-dev',
            '--dev',
            '--stats',
        ]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('total packages', $out);
        $this->assertStringContainsString('runtime:', $out);
    }

    public function testOnlySubtree(): void
    {
        [$code, $out] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--only',
            'acme/http',
        ]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('acme/http', $out);
        // app-core is above acme/http so shouldn't appear in its subtree.
        $this->assertStringNotContainsString('app-core', $out);
    }

    public function testOnlyUnknownPackageExits2(): void
    {
        [$code, , $err] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--only',
            'nope/nope',
        ]);
        $this->assertSame(2, $code);
        $this->assertStringContainsString('not found', $err);
    }

    public function testReverseLookup(): void
    {
        [$code, $out] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--reverse',
            'psr/log',
        ]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('acme/app-core', $out);
        $this->assertStringContainsString('acme/http', $out);
    }

    public function testReverseLookupUnknownExits2(): void
    {
        [$code] = $this->invoke([
            dirname(__DIR__) . '/tests/fixtures/simple',
            '--reverse',
            'nope/nope',
        ]);
        $this->assertSame(2, $code);
    }

    public function testCircularFixtureTreeMarksCycle(): void
    {
        [$code, $out] = $this->invoke([dirname(__DIR__) . '/tests/fixtures/circular']);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('(cycle)', $out);
    }
}
