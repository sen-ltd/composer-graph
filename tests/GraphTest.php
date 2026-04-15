<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\Graph;
use SenLtd\ComposerGraph\LockfileParser;

final class GraphTest extends TestCase
{
    public function testEdgesFromSimple(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $edges = $g->edgesFrom('acme/app-core');
        $this->assertSame(['acme/http', 'psr/log'], $edges);
    }

    public function testPlatformExcludedByDefault(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $this->assertNotContains('php', $g->edgesFrom('acme/app-core'));
    }

    public function testPlatformIncludedWhenEnabled(): void
    {
        $g = new Graph(
            LockfileParser::parseFile(Support::fixture('simple')),
            includeDev: false,
            includePlatform: true,
        );
        $this->assertContains('php', $g->edgesFrom('acme/app-core'));
        $this->assertSame([], $g->edgesFrom('php'));
    }

    public function testRootsInfersFromInboundEdges(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $this->assertSame(['acme/app-core'], $g->roots());
    }

    public function testDevIncludedOnlyWhenRequested(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $g = new Graph($lock, includeDev: false);
        $this->assertSame(['acme/lib'], $g->roots());
        $gDev = new Graph($lock, includeDev: true);
        // Dev roots add phpunit/phpunit.
        $this->assertContains('phpunit/phpunit', $gDev->roots());
        $this->assertContains('acme/lib', $gDev->roots());
    }

    public function testWalkHandlesCycles(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('circular')));
        $seen = [];
        $g->walk('acme/a', function (string $n) use (&$seen): void {
            $seen[] = $n;
        });
        $this->assertContains('acme/a', $seen);
        $this->assertContains('acme/b', $seen);
        $this->assertContains('acme/c', $seen);
        // Cycle should not cause infinite walk.
        $this->assertLessThan(20, count($seen));
    }

    public function testDepthLimit(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $visited = [];
        $g->walk('acme/app-core', function (string $n, int $d) use (&$visited): void {
            $visited[$n] = $d;
        }, maxDepth: 1);
        $this->assertArrayHasKey('acme/app-core', $visited);
        $this->assertArrayHasKey('acme/http', $visited);
        // psr/log is at depth 2 via acme/http; it should be at depth 1 via direct edge though.
        // So depth 1 does include it.
        $this->assertArrayHasKey('psr/log', $visited);
    }

    public function testDependentsReverseLookup(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $deps = $g->dependents('psr/log');
        $this->assertSame(['acme/app-core', 'acme/http'], $deps);
    }

    public function testReplaceMechanism(): void
    {
        // In the circular fixture, acme/replacer replaces psr/log-implementation.
        // If we construct a synthetic require on psr/log-implementation it should resolve.
        $g = new Graph(LockfileParser::parseFile(Support::fixture('circular')));
        $this->assertSame('acme/replacer', $g->resolve('psr/log-implementation'));
        // Concrete packages still win.
        $this->assertSame('acme/a', $g->resolve('acme/a'));
    }

    public function testStats(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $g = new Graph($lock, includeDev: true);
        $s = $g->stats();
        $this->assertSame(4, $s['total']);
        $this->assertSame(2, $s['runtime']);
        $this->assertSame(2, $s['dev']);
        $this->assertGreaterThan(0, $s['direct']);
        $this->assertGreaterThanOrEqual(0, $s['maxDepth']);
    }

    public function testStatsDetectsCycles(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('circular')));
        $s = $g->stats();
        $this->assertGreaterThan(0, $s['cycles']);
    }

    public function testIsPlatformName(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $this->assertTrue($g->isPlatformName('php'));
        $this->assertTrue($g->isPlatformName('ext-mbstring'));
        $this->assertTrue($g->isPlatformName('lib-curl'));
        $this->assertFalse($g->isPlatformName('acme/app-core'));
    }
}
