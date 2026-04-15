<?php

declare(strict_types=1);

namespace SenLtd\ComposerGraph\Tests\Formatters;

use PHPUnit\Framework\TestCase;
use SenLtd\ComposerGraph\Formatters\DotFormatter;
use SenLtd\ComposerGraph\Graph;
use SenLtd\ComposerGraph\LockfileParser;
use SenLtd\ComposerGraph\Tests\Support;

final class DotFormatterTest extends TestCase
{
    public function testEmitsDigraph(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new DotFormatter($g))->format(['acme/app-core']);
        $this->assertStringStartsWith('digraph composer', $out);
        $this->assertStringContainsString('rankdir=LR', $out);
        $this->assertStringContainsString('"acme/app-core" -> "acme/http"', $out);
        $this->assertStringContainsString('"acme/app-core" -> "psr/log"', $out);
        $this->assertStringEndsWith("}\n", $out);
    }

    public function testNodeLabelsIncludeVersion(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('simple')));
        $out = (new DotFormatter($g))->format(['acme/app-core']);
        $this->assertStringContainsString('acme/app-core\\\\n1.2.0', $out);
    }

    public function testHandlesCircular(): void
    {
        $g = new Graph(LockfileParser::parseFile(Support::fixture('circular')));
        $out = (new DotFormatter($g))->format(['acme/a']);
        $this->assertStringContainsString('"acme/a" -> "acme/b"', $out);
        $this->assertStringContainsString('"acme/c" -> "acme/a"', $out);
    }
}
