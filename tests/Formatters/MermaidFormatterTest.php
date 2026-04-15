<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests\Formatters;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\Formatters\MermaidFormatter;
use SenLtd\ComposerGraph\Graph;
use SenLtd\ComposerGraph\LockfileParser;
use SenLtd\ComposerGraph\Tests\Support;

final class MermaidFormatterTest extends TestCase
{
    public function testEmitsGraphLr(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new MermaidFormatter($g))->format(['acme/app-core']);
        $this->assertStringStartsWith("graph LR\n", $out);
        $this->assertStringContainsString('acme/app-core<br/>1.2.0', $out);
        $this->assertStringContainsString(' --> ', $out);
    }

    public function testStableNodeIds(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $a = (new MermaidFormatter($g))->format(['acme/app-core']);
        $b = (new MermaidFormatter($g))->format(['acme/app-core']);
        $this->assertSame($a, $b);
    }

    public function testDevClassApplied(): void
    {
        $lock = LockfileParser::parseFile(Support::fixture('with-dev'));
        $g = new Graph($lock, includeDev: true);
        $out = (new MermaidFormatter($g))->format($g->roots());
        $this->assertStringContainsString('classDef dev', $out);
        $this->assertStringContainsString(' dev;', $out);
    }

    public function testEscapesQuotes(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new MermaidFormatter($g))->format(['acme/app-core']);
        $this->assertStringNotContainsString('""', $out); // shouldn't have broken double-quotes
    }
}
