<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests\Formatters;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\Formatters\TreeFormatter;
use SenLtd\ComposerGraph\Graph;
use SenLtd\ComposerGraph\LockfileParser;
use SenLtd\ComposerGraph\Tests\Support;

final class TreeFormatterTest extends TestCase
{
    public function testRenderSimple(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new TreeFormatter($g))->format(['acme/app-core']);
        $this->assertStringContainsString('acme/app-core 1.2.0', $out);
        $this->assertStringContainsString('├── acme/http', $out);
        $this->assertStringContainsString('└── psr/log', $out);
    }

    public function testRenderDepthLimit(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new TreeFormatter($g, maxDepth: 1))->format(['acme/app-core']);
        $this->assertStringContainsString('acme/http', $out);
        // At depth 1 we still show direct deps of the root. psr/log under acme/http (depth 2) should NOT show.
        $lines = explode("\n", trim($out));
        // Count "psr/log" occurrences: should be 1 (the direct edge from app-core), not 2.
        $count = 0;
        foreach ($lines as $l) {
            if (str_contains($l, 'psr/log')) {
                $count++;
            }
        }
        $this->assertSame(1, $count);
    }

    public function testRenderMarksCycles(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('circular')));
        $out = (new TreeFormatter($g))->format(['acme/a']);
        $this->assertStringContainsString('(cycle)', $out);
    }

    public function testEmptyRootsReturnsNotice(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new TreeFormatter($g))->format([]);
        $this->assertStringContainsString('no packages', $out);
    }

    public function testDevTag(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $g = new Graph($lock, includeDev: true);
        $out = (new TreeFormatter($g))->format(['phpunit/phpunit']);
        $this->assertStringContainsString('[dev]', $out);
    }
}
